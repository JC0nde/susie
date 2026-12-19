const modal = document.getElementById('search-modal');
const trigger = document.getElementById('search-trigger');
const input = document.getElementById('search-input');
const results = document.getElementById('search-results');
// Translated messages come from data attributes set by components/header.php.
const msg = (key, fallback) => (modal && modal.dataset[key]) || fallback;

let wordChunkKeys = null;    // Set of word-chunk letters that actually exist on disk
let docsChunkSize = null;    // how many docs per docs-{n}.json file
let docsCount = 0;           // total indexed doc count
let chunkCache = new Map();  // letter -> { word: { docId: weight } }
let docsCache = new Map();   // chunk index -> [ {title, slug, ...}, ... ]
let activeIndex = -1;
let debounceTimer = null;
let textCache = new Map();   // doc id -> plain text of the article
let renderedQuery = '';      // query that produced the results on screen
let searchId = 0;            // lets us ignore answers from outdated searches
let indexVersion = '';       // cache busting of the index files

const LIGATURES = { 'œ': 'oe', 'æ': 'ae', 'ø': 'o' };

// Same rule as susie_fold() in functions.php: change both together.
function normalize(str) {
    return str.toLowerCase()
        .normalize('NFD')
        .replace(/\p{Mn}/gu, '')
        .replace(/[œæø]/g, c => LIGATURES[c]);
}

function tokenize(str) {
    return (normalize(str).match(/[a-z0-9]+/g) || []).filter(w => w.length >= 2 || /^[0-9]$/.test(w));
}

function chunkKeyOf(word) {
    return /^[0-9]/.test(word) ? '0' : word[0];
}

function escapeHTML(str) {
    return String(str ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
}

// Levenshtein edit distance with an early-exit bound, so a fuzzy scan
// across a whole letter-chunk stays cheap.
function levenshtein(a, b, maxDistance) {
    if (a === b) return 0;
    const al = a.length, bl = b.length;
    if (Math.abs(al - bl) > maxDistance) return maxDistance + 1;

    let prev = new Array(bl + 1);
    let curr = new Array(bl + 1);
    for (let j = 0; j <= bl; j++) prev[j] = j;

    for (let i = 1; i <= al; i++) {
        curr[0] = i;
        let rowMin = curr[0];
        for (let j = 1; j <= bl; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            curr[j] = Math.min(prev[j] + 1, curr[j - 1] + 1, prev[j - 1] + cost);
            if (curr[j] < rowMin) rowMin = curr[j];
        }
        if (rowMin > maxDistance) return maxDistance + 1;
        [prev, curr] = [curr, prev];
    }
    return prev[bl];
}

// Short words stay exact/prefix-only — fuzzy matching on 2-3 letter
// words produces mostly noise (too many neighbors within distance 1).
function fuzzyThreshold(len) {
    if (len <= 3) return 0;
    if (len <= 5) return 1;
    return 2;
}

async function fetchJSON(url, options) {
    const res = await fetch(url, options);
    if (!res.ok) throw new Error(`${url} -> ${res.status}`);
    return res.json();
}

async function ensureManifestLoaded() {
    if (wordChunkKeys) return;
    const manifest = await fetchJSON('/search/manifest.json', { cache: 'no-cache' });
    indexVersion = manifest.version || '';
    wordChunkKeys = new Set(manifest.wordChunks.map(String));
    docsChunkSize = manifest.docsChunkSize;
    docsCount = manifest.docsCount;
}

// The cache stores the *promise*, not the result: parallel callers asking for
// the same file share one request instead of each starting their own.
function cached(cache, key, load) {
    if (!cache.has(key)) {
        cache.set(key, load().catch(err => { cache.delete(key); throw err; }));
    }
    return cache.get(key);
}

async function getWordChunk(key) {
    if (!wordChunkKeys.has(key)) return null;
    return cached(chunkCache, key, () => fetchJSON(`/search/idx-${key}.json?v=${indexVersion}`));
}

// Docs are only ever fetched for the handful of ids that actually scored
// a hit — never the whole catalog up front. chunkIndex = Math.floor(id / docsChunkSize).
async function getDocsChunk(chunkIndex) {
    if (chunkIndex * docsChunkSize >= docsCount) return null;
    return cached(docsCache, chunkIndex, () => fetchJSON(`/search/docs-${chunkIndex}.json?v=${indexVersion}`));
}

async function getDoc(id) {
    const chunkIndex = Math.floor(id / docsChunkSize);
    const chunk = await getDocsChunk(chunkIndex);
    return chunk ? chunk[id % docsChunkSize] : null;
}

// How well an indexed word matches a query word: exact hit > prefix hit
// (nice for live typing) > Levenshtein fallback for typos. 0 = no match.
// Used both for scoring and for highlighting, so the two always agree.
function matchStrength(word, candidate) {
    if (candidate === word) return 3;
    if (candidate.startsWith(word)) return 2;

    // No typo tolerance on numbers: 2024 must not match 2023.
    const threshold = /^[0-9]+$/.test(word) ? 0 : fuzzyThreshold(word.length);

    // Cheap length check first: skips the DP for most of the chunk.
    if (threshold === 0 || Math.abs(candidate.length - word.length) > threshold) return 0;
    const dist = levenshtein(word, candidate, threshold);
    return dist <= threshold ? 1 / (dist + 1) : 0;
}

// Scores every doc against a single query word. Everything is scoped to one
// letter-chunk (à la Pagefind), so we only ever download the handful of
// chunks actually touched by the query.
async function scoreWord(word, scores) {
    const chunk = await getWordChunk(chunkKeyOf(word));
    if (!chunk) return;

    for (const [indexedWord, postings] of Object.entries(chunk)) {
        const matchWeight = matchStrength(word, indexedWord);
        if (matchWeight === 0) continue;

        for (const [docId, weight] of Object.entries(postings)) {
            const id = Number(docId);
            scores.set(id, (scores.get(id) || 0) + weight * matchWeight);
        }
    }
}

// A missing text file only costs the excerpt, never the result itself.
async function getText(id) {
    try {
        return await cached(textCache, id, () => fetchJSON(`/search/text-${id}.json?v=${indexVersion}`));
    } catch (err) {
        return '';
    }
}

// Positions of the words in `text` that match the query. Folding can change
// the length ("œ" -> "oe"), so `map` points each folded character back to its
// position in the original string.
function findHits(text, words) {
    let folded = '';
    const map = [];
    for (let i = 0; i < text.length; i++) {
        const piece = normalize(text[i]);
        folded += piece;
        for (let k = 0; k < piece.length; k++) map.push(i);
    }
    const hits = [];
    for (const m of folded.matchAll(/[a-z0-9]+/g)) {
        const word = words.find(w => chunkKeyOf(w) === chunkKeyOf(m[0]) && matchStrength(w, m[0]) > 0);
        if (word) hits.push({ start: map[m.index], end: map[m.index + m[0].length - 1] + 1, word });
    }
    return hits;
}

// Escapes text[from..to] and wraps the hits it contains in <mark>.
function highlight(text, hits, from = 0, to = text.length) {
    let html = '';
    let pos = from;
    for (const hit of hits) {
        if (hit.start < from || hit.end > to) continue;
        html += escapeHTML(text.slice(pos, hit.start));
        html += `<mark style="background: #ffe066; color: #121212;">${escapeHTML(text.slice(hit.start, hit.end))}</mark>`;
        pos = hit.end;
    }
    return html + escapeHTML(text.slice(pos, to));
}

// Picks the passage containing the most different query words.
function makeExcerpt(text, words) {
    const hits = findHits(text, words);
    if (hits.length === 0) return null;

    let best = hits[0];
    let bestCount = 0;
    for (const hit of hits) {
        const nearby = hits.filter(h => h.start >= hit.start && h.end <= hit.start + 90);
        const count = new Set(nearby.map(h => h.word)).size;
        if (count > bestCount) { best = hit; bestCount = count; }
    }

    // About 50 characters before and 100 after, cut on spaces.
    let from = Math.max(0, best.start - 50);
    let to = Math.min(text.length, best.start + 100);
    if (from > 0) from = text.lastIndexOf(' ', from) + 1;
    if (to < text.length) {
        const space = text.indexOf(' ', to);
        to = space === -1 ? text.length : space;
    }

    return (from > 0 ? '… ' : '') + highlight(text, hits, from, to) + (to < text.length ? ' …' : '');
}

async function runSearch(query) {
    const words = tokenize(query);
    if (words.length === 0) return [];
    await ensureManifestLoaded(); // typing can start before it has arrived

    // One score map per word, then keep only docs matching EVERY word.
    const perWord = await Promise.all(words.map(async w => {
        const wordScores = new Map();
        await scoreWord(w, wordScores);
        return wordScores;
    }));

    const scores = new Map();
    for (const id of perWord[0].keys()) {
        if (perWord.every(m => m.has(id))) {
            scores.set(id, perWord.reduce((sum, m) => sum + m.get(id), 0));
        }
    }

    const topIds = [...scores.entries()]
        .sort((a, b) => b[1] - a[1])
        .slice(0, 10) // each result costs one text-{id}.json request
        .map(([id]) => id);

    const matches = await Promise.all(topIds.map(async id => {
        const [doc, text] = await Promise.all([getDoc(id), getText(id)]);
        if (!doc) return null;
        return {
            ...doc,
            titleHTML: highlight(doc.title, findHits(doc.title, words)),
            // No hit in the body (title/description match): show the description.
            excerptHTML: makeExcerpt(text, words)
                ?? highlight(doc.description || '', findHits(doc.description || '', words)),
        };
    }));
    return matches.filter(Boolean);
}

function renderResults(matches) {
    results.innerHTML = '';
    activeIndex = -1;

    if (matches.length === 0) {
        results.innerHTML = '<li style="color: var(--muted-color); font-family: monospace;">' + msg('noResults', 'No results found.') + '</li>';
        return;
    }

    matches.forEach(item => {
        const li = document.createElement('li');
        li.style.margin = '10px 0';
        li.style.transition = 'all 0.1s ease';
        li.innerHTML = `<a href="${item.slug}" style="color: var(--accent-color); text-decoration: none; display: inline-block; width: 100%;"><strong>${item.titleHTML}</strong></a><br><small style="color: var(--muted-color);">${item.excerptHTML}</small>`;
        results.appendChild(li);
    });
}

if (trigger && modal) {

    // The modal is hidden by the stylesheet, so style.display starts empty:
    // test for "block", never for "none".
    const isOpen = () => modal.style.display === 'block';

    async function openSearch() {
        modal.style.display = 'block';
        input.focus();
        try {
            await ensureManifestLoaded();
        } catch (err) {
            results.innerHTML = '<li style="color: var(--muted-color); font-family: monospace;">' + msg('unavailable', 'Search index unavailable.') + '</li>';
        }
    }

    function closeSearch() {
        if (!isOpen()) return;
        modal.style.display = 'none';
        trigger.focus();
        input.value = '';
        clearTimeout(debounceTimer);
        searchId++;
        results.innerHTML = '';
        activeIndex = -1;
    }

    trigger.addEventListener('click', openSearch);

    window.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            isOpen() ? closeSearch() : openSearch();
        }
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault(); /* Securite : Bloque la recherche native du navigateur */
            if (!isOpen()) {
                openSearch();
            }
        }
        if (e.key === 'Escape') closeSearch();
    });

    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeSearch();
    });

    function updateSelection(links) {
        Array.from(links).forEach((link, index) => {
            if (index === activeIndex) {
                link.style.background = 'var(--accent-color)';
                link.style.color = '#121212';
                link.focus();
            } else {
                link.style.background = 'none';
                link.style.color = 'var(--accent-color)';
            }
        });
    }

    window.addEventListener('keydown', (e) => {
        const links = results.getElementsByTagName('a');
        if (links.length === 0 || !isOpen()) return;

        if (e.key === 'Enter') {
            // A single result opens directly, but only if it answers what is
            // currently typed (not a previous query still on screen).
            const onlyOne = links.length === 1 && renderedQuery === input.value.trim();
            const target = activeIndex >= 0 ? links[activeIndex] : (onlyOne ? links[0] : null);
            if (target) {
                e.preventDefault();
                target.click();
            }
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIndex++;
            if (activeIndex >= links.length) activeIndex = 0;
            updateSelection(links);
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex--;
            if (activeIndex < 0) activeIndex = links.length - 1;
            updateSelection(links);
        }
    });

    input.addEventListener('input', (e) => {
        const query = e.target.value.trim();
        clearTimeout(debounceTimer);
        const currentId = ++searchId;

        if (query.length < 2) {
            results.innerHTML = '';
            activeIndex = -1;
            return;
        }

        // Small debounce: avoids firing a fetch/scoring pass on every keystroke.
        debounceTimer = setTimeout(async () => {
            try {
                const matches = await runSearch(query);
                if (currentId === searchId) {
                    renderResults(matches);
                    renderedQuery = query;
                }
            } catch (err) {
                console.error(err);
                if (currentId === searchId) {
                    results.innerHTML = '<li style="color: var(--muted-color); font-family: monospace;">' + msg('unavailable', 'Search index unavailable.') + '</li>';
                }
            }
        }, 120);
    });
}
