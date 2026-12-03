// Registration draft: survives a refresh, not a new session, and is stored AES-GCM encrypted.
// The key is non-extractable and stays in IndexedDB, so the stored data is unreadable on its own.
// It does not protect against someone using this same open tab, or against scripts running on this site.
// Without Web Crypto (plain http outside localhost) nothing is saved at all.
// shortcut: files share one slot, so a second registration tab drops the first tab's saved files; key by draft id if that matters.
const NAME = 'sf-register-draft';
let queue = Promise.resolve();

function store(run) {
    return new Promise((resolve, reject) => {
        const open = indexedDB.open(NAME, 1);
        open.onupgradeneeded = () => open.result.createObjectStore('files');
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
            const transaction = open.result.transaction('files', 'readwrite');
            const request = run(transaction.objectStore('files'));
            transaction.oncomplete = () => { open.result.close(); resolve(request.result); };
            transaction.onabort = () => { open.result.close(); reject(transaction.error); };
        };
    });
}
// Writes run one after another so an older one never lands last; a failure only means no draft.
const later = task => (queue = queue.then(task).catch(() => {}));

let keyPromise;
const key = () => (keyPromise ||= (async () => {
    const existing = await store(files => files.get('key'));
    if (existing) return existing;
    const created = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
    await store(files => files.put(created, 'key'));
    return created;
})());

async function seal(bytes) {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    return { iv, data: await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await key(), bytes) };
}
const unseal = async ({ iv, data }) => crypto.subtle.decrypt({ name: 'AES-GCM', iv }, await key(), data);

const toText = buffer => btoa(new Uint8Array(buffer).reduce((text, byte) => text + String.fromCharCode(byte), ''));
const toBytes = text => Uint8Array.from(atob(text), char => char.charCodeAt(0));

export function saveDraft(value) {
    return later(async () => {
        const { iv, data } = await seal(new TextEncoder().encode(JSON.stringify({ ...value, savedAt: Date.now() })));
        sessionStorage.setItem(NAME, `${toText(iv)}.${toText(data)}`);
    });
}
export function saveFiles(files) {
    const chosen = Object.entries(files).filter(([, file]) => file);
    return later(async () => {
        const sealed = await Promise.all(chosen.map(async ([field, file]) => ({ field, name: file.name, type: file.type, ...await seal(await file.arrayBuffer()) })));
        await store(db => db.put(sealed, 'draft'));
    });
}
export function clearDraft() {
    return later(async () => {
        sessionStorage.removeItem(NAME);
        await store(db => db.delete('draft'));
    });
}
export async function loadDraft() {
    try {
        localStorage.removeItem(NAME); // plain copy left by an earlier build
        const [iv, data] = (sessionStorage.getItem(NAME) || '').split('.');
        if (!data) throw new Error('no draft');
        const draft = JSON.parse(new TextDecoder().decode(await unseal({ iv: toBytes(iv), data: toBytes(data) })));
        if (Date.now() - draft.savedAt >= 86400000) throw new Error('expired');
        draft.files = {};
        for (const item of await store(db => db.get('draft')) || []) draft.files[item.field] = new File([await unseal(item)], item.name, { type: item.type });
        return draft;
    } catch {
        await clearDraft();
        return null;
    }
}
