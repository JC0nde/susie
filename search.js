const modal = document.getElementById('search-modal');
const trigger = document.getElementById('search-trigger');
const input = document.getElementById('search-input');
const results = document.getElementById('search-results');

let wordChunkKeys = null;    // Set of word-chunk letters that actually exist on disk
let docsChunkSize = null;    // how many docs per docs-{n}.json file
let docsCount = 0;           // total indexed doc count
let chunkCache = new Map();  // letter -> { word: { docId: weight } }
let docsCache = new Map();   // chunk index -> [ {title, slug, ...}, ... ]
let activeIndex = -1;
let debounceTimer = null;

const ACCENTS = { 'à':'a','â':'a','ä':'a','é':'e','è':'e','ê':'e','ë':'e','î':'i','ï':'i','ô':'o','ö':'o','ù':'u','û':'u','ü':'u','ç':'c' };

function normalize(str) {
    return str.toLowerCase().replace(/[àâäéèêëîïôöùûüç]/g, c => ACCENTS[c] || c);
}

function tokenize(str) {
    return (normalize(str).match(/[a-z0-9]+/g) || []).filter(w => w.length >= 2);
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

async function fetchJSON(url) {
    const res = await fetch(url);
    if (!res.ok) throw new Error(`${url} -> ${res.status}`);
    return res.json();
}

async function ensureManifestLoaded() {
    if (wordChunkKeys) return;
    const manifest = await fetchJSON('/search/manifest.json');
    wordChunkKeys = new Set(manifest.wordChunks);
    docsChunkSize = manifest.docsChunkSize;
    docsCount = manifest.docsCount;
}

async function getWordChunk(key) {
    if (!wordChunkKeys.has(key)) return null;
    if (chunkCache.has(key)) return chunkCache.get(key);
    const data = await fetchJSON(`/search/idx-${key}.json`);
    chunkCache.set(key, data);
    return data;
}

// Docs are only ever fetched for the handful of ids that actually scored
// a hit — never the whole catalog up front. chunkIndex = Math.floor(id / docsChunkSize).
async function getDocsChunk(chunkIndex) {
    if (chunkIndex * docsChunkSize >= docsCount) return null;
    if (docsCache.has(chunkIndex)) return docsCache.get(chunkIndex);
    const data = await fetchJSON(`/search/docs-${chunkIndex}.json`);
    docsCache.set(chunkIndex, data);
    return data;
}

async function getDoc(id) {
    const chunkIndex = Math.floor(id / docsChunkSize);
    const chunk = await getDocsChunk(chunkIndex);
    return chunk ? chunk[id % docsChunkSize] : null;
}

// Scores every doc against a single query word: exact hit > prefix hit
// (nice for live typing) > Levenshtein fallback for typos. Everything is
// scoped to one letter-chunk (à la Pagefind), so we only ever download
// the handful of chunks actually touched by the query.
async function scoreWord(word, scores) {
    const chunk = await getWordChunk(chunkKeyOf(word));
    if (!chunk) return;

    const threshold = fuzzyThreshold(word.length);

    for (const [indexedWord, postings] of Object.entries(chunk)) {
        let matchWeight = 0;

        if (indexedWord === word) {
            matchWeight = 3;
        } else if (indexedWord.startsWith(word)) {
            matchWeight = 2;
        } else if (threshold > 0 && Math.abs(indexedWord.length - word.length) <= threshold) {
            // Cheap length check first: a word whose length differs by more
            // than the threshold can never be within Levenshtein distance
            // of it, so this skips the DP entirely for most of the chunk.
            const dist = levenshtein(word, indexedWord, threshold);
            if (dist <= threshold) matchWeight = 1 / (dist + 1);
        }

        if (matchWeight === 0) continue;

        for (const [docId, weight] of Object.entries(postings)) {
            const id = Number(docId);
            scores.set(id, (scores.get(id) || 0) + weight * matchWeight);
        }
    }
}

async function runSearch(query) {
    const words = tokenize(query);
    if (words.length === 0) return [];

    const scores = new Map();
    await Promise.all(words.map(w => scoreWord(w, scores)));

    const topIds = [...scores.entries()]
        .sort((a, b) => b[1] - a[1])
        .slice(0, 20)
        .map(([id]) => id);

    const matches = await Promise.all(topIds.map(getDoc));
    return matches.filter(Boolean);
}

function renderResults(matches) {
    results.innerHTML = '';
    activeIndex = -1;

    if (matches.length === 0) {
        results.innerHTML = '<li style="color: var(--muted-color); font-family: monospace;">Aucun résultat trouvé.</li>';
        return;
    }

    matches.forEach(item => {
        const li = document.createElement('li');
        li.style.margin = '10px 0';
        li.style.transition = 'all 0.1s ease';
        li.innerHTML = `<a href="${item.slug}" style="color: var(--accent-color); text-decoration: none; display: inline-block; width: 100%;"><strong>${escapeHTML(item.title)}</strong></a><br><small style="color: var(--muted-color);">${escapeHTML(item.description || '')}</small>`;
        results.appendChild(li);
    });
}

if (trigger && modal) {

    async function openSearch() {
        modal.style.display = 'block';
        input.focus();
        try {
            await ensureManifestLoaded();
        } catch (err) {
            results.innerHTML = '<li style="color: var(--muted-color); font-family: monospace;">Index de recherche indisponible.</li>';
        }
    }

    function closeSearch() {
        modal.style.display = 'none';
        input.value = '';
        results.innerHTML = '';
        activeIndex = -1;
    }

    trigger.addEventListener('click', openSearch);

    window.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            e.preventDefault();
            modal.style.display === 'none' ? openSearch() : closeSearch();
        }
        if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
            e.preventDefault(); /* Securite : Bloque la recherche native du navigateur */
            if (modal.style.display === 'none' || !modal.style.display) {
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
        if (links.length === 0 || modal.style.display === 'none') return;

        if (e.key === 'Enter' && activeIndex >= 0) {
            e.preventDefault();
            links[activeIndex].click();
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

        if (query.length < 2 || !wordChunkKeys) {
            results.innerHTML = '';
            activeIndex = -1;
            return;
        }

        // Small debounce: avoids firing a fetch/scoring pass on every keystroke.
        debounceTimer = setTimeout(async () => {
            const matches = await runSearch(query);
            renderResults(matches);
        }, 120);
    });
}
