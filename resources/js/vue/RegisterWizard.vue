<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import DocThumb from './register/DocThumb.vue';
import Field from './register/Field.vue';
import BankSelect from './register/BankSelect.vue';
import UploadCard from './register/UploadCard.vue';
import { extractInk } from './register/signature.js';
import { clearDraft, saveDraft, saveFiles } from './register/draft.js';

const props = defineProps({
    action: String, checkUrl: String, csrf: String, loginUrl: String, pendingUrl: String,
    termsUrl: String, logoUrl: String, studioUrl: String, countries: Object, draft: Object,
});

const steps = ['Jenis Akun', 'Kontak', 'Alamat', 'Dokumen', 'Rekening', 'Keamanan', 'Tinjau'];
const titles = ['Daftar Akun Soundfresh', 'Informasi Kontak', 'Informasi Alamat', 'Dokumen Verifikasi', 'Informasi Rekening Bank', 'Keamanan Akun', 'Tinjau Pendaftaran'];
const descriptions = [
    'Mulai perjalanan musikmu bersama Soundfresh Aggregator.',
    'Isi data penanggung jawab akun.',
    'Masukkan alamat sesuai data identitas atau legalitas usaha.',
    'Unggah dokumen untuk proses verifikasi akun Soundfresh.',
    'Masukkan rekening untuk keperluan pembayaran royalti.',
    'Buat informasi login yang aman untuk akun Soundfresh.',
    'Periksa kembali data sebelum mengirim pendaftaran.',
];
const features = [
    ['rocket_launch', 'Distribusi Global', 'Ke 100+ platform streaming.'],
    ['storage', 'Royalti Transparan', 'Laporan real-time dan detail.'],
    ['bar_chart', 'Publishing & Katalog', 'Kelola rilis dan hak cipta musikmu.'],
];
const positions = [['direktur_utama', 'Direktur Utama'], ['direktur', 'Direktur']];
const step = ref(0);
const busy = ref(false);
const done = ref(false);
const errors = ref({});
const generalError = ref('');
const signatureCanvas = ref(null);
const termsDialog = ref(null);
const signed = ref(false);
let drawing = false;
let signatureData = null;

const form = reactive({
    registrationtype: '', companyname: '', nibcompany_num: '', npwpcompany_num: '', position: '',
    firstname: '', lastname: '', email: '', phone: '', ktp_num: '', npwppersonal_num: '',
    country: 'ID', provinceid: '', cityid: '', districtid: '', villageid: '', zip: '', state: '', city: '', address1: '', address2: '',
    bankcountry: 'ID', bankname: '', bankbranch: '', bankaccountname: '', bankaccountnumber: '',
    password: '', password_confirmation: '', contract_agree: false, stampfee_agree: false, declaration: false,
});
const files = reactive({ ktp: null, npwppersonal: null, nibcompany: null, npwpcompany: null, deed: null, establishment: null });

// Passwords are never part of the draft; see register/draft.js for how the rest is kept.
const draftFields = Object.keys(form).filter(key => !['password', 'password_confirmation'].includes(key));
if (props.draft) {
    for (const key of draftFields) if (typeof props.draft.form[key] === typeof form[key]) form[key] = props.draft.form[key];
    Object.assign(files, props.draft.files);
    signatureData = props.draft.signature;
    // The password is not stored, so never resume past the step that asks for it.
    if (form.registrationtype) step.value = Math.min(props.draft.step, 5);
}
function keepDraft() {
    if (done.value || !form.registrationtype) return;
    saveDraft({ step: step.value, signature: signatureData, form: Object.fromEntries(draftFields.map(key => [key, form[key]])) });
}
// Furthest step reached; the step list jumps anywhere up to it. A new account type starts over.
const reached = ref(step.value);
watch(step, value => { reached.value = Math.max(reached.value, value); });
watch(() => form.registrationtype, () => { reached.value = step.value; });
watch([() => JSON.stringify(draftFields.map(key => form[key])), step], keepDraft);
watch(() => Object.values(files), () => { if (!done.value) saveFiles({ ...files }); });
const regions = reactive({ provinces: [], cities: [], districts: [], villages: [], postcodes: [] });
const isCompany = computed(() => form.registrationtype === 'company');
// Digits only, with an optional leading +; also cleans pasted text.
watch(() => form.phone, value => { form.phone = value.replace(/(?!^\+)\D/g, ''); });
// Shown while typing: the number needs a country code and no trunk zero.
const phoneWarning = computed(() => /^(0|\+0|\+620)/.test(form.phone)
    ? 'Jangan diawali angka 0. Gunakan kode negara, misalnya +62 lalu nomor HP tanpa 0: +6281234567890.'
    : form.phone && !form.phone.startsWith('+') ? 'Awali dengan tanda + dan kode negara, misalnya +62 untuk Indonesia.' : '');
// Characters that cannot appear in an email address are dropped as they are typed.
watch(() => form.email, value => { form.email = value.replace(/[^A-Za-z0-9._%+\-'@]/g, ''); });
watch(() => form.ktp_num, value => { form.ktp_num = value.replace(/\D/g, ''); });
// A name picked or typed for one country means nothing in another.
watch(() => form.bankcountry, () => { form.bankname = ''; delete errors.value.bankname; });
const sortedCountries = computed(() => Object.entries(props.countries || {}).sort((a, b) => a[1].localeCompare(b[1])));

function setFile(name, file) {
    files[name] = file;
    delete errors.value[name];
    const message = file ? fileError(name, '') : '';
    if (message) errors.value = { ...errors.value, [name]: [message] };
}
// The banner goes once every marked field is fixed; other general errors stay.
watch(() => Object.keys(errors.value).length, count => { if (!count && generalError.value === 'Periksa isian yang ditandai.') generalError.value = ''; });
function errorFor(key) { return errors.value[key]?.[0] || ''; }
function clearErrors() { errors.value = {}; generalError.value = ''; }
async function getRegions(type, url) {
    try {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Data wilayah tidak tersedia.');
        regions[type] = await response.json();
    } catch { generalError.value = 'Data wilayah gagal dimuat. Periksa koneksi lalu coba lagi.'; }
}
function resetRegion(level) {
    if (level <= 1) { form.cityid = ''; regions.cities = []; }
    if (level <= 2) { form.districtid = ''; regions.districts = []; }
    if (level <= 3) { form.villageid = ''; regions.villages = []; }
    form.zip = ''; regions.postcodes = [];
}
function regionChange(level) {
    resetRegion(level);
    if (level === 1 && form.provinceid) getRegions('cities', `/regions/children?parent_code=${encodeURIComponent(form.provinceid)}`);
    if (level === 2 && form.cityid) getRegions('districts', `/regions/children?parent_code=${encodeURIComponent(form.cityid)}`);
    if (level === 3 && form.districtid) getRegions('villages', `/regions/children?parent_code=${encodeURIComponent(form.districtid)}`);
    if (level === 4 && form.villageid) getRegions('postcodes', `/regions/postcode?parent_code=${encodeURIComponent(form.villageid)}`);
}
onMounted(() => {
    getRegions('provinces', '/regions/provinces');
    // Reload the lists behind a restored address.
    if (form.provinceid) getRegions('cities', `/regions/children?parent_code=${encodeURIComponent(form.provinceid)}`);
    if (form.cityid) getRegions('districts', `/regions/children?parent_code=${encodeURIComponent(form.cityid)}`);
    if (form.districtid) getRegions('villages', `/regions/children?parent_code=${encodeURIComponent(form.districtid)}`);
    if (form.villageid) getRegions('postcodes', `/regions/postcode?parent_code=${encodeURIComponent(form.villageid)}`);
});

const documents = computed(() => isCompany.value
    ? [['ktp', 'KTP penanggung jawab'], ['nibcompany', 'NIB'], ['npwpcompany', 'NPWP perusahaan'], ['deed', 'Akta pendirian'], ['establishment', 'SK pendirian']]
    : [['ktp', 'Foto KTP'], ['npwppersonal', 'NPWP pribadi']]);

// Field to wizard step, so server errors open the step that holds the field.
const fieldSteps = [
    ['registrationtype'],
    ['companyname', 'nibcompany_num', 'npwpcompany_num', 'position', 'firstname', 'lastname', 'email', 'phone', 'ktp_num', 'npwppersonal_num'],
    ['country', 'provinceid', 'cityid', 'districtid', 'villageid', 'zip', 'state', 'city', 'address1', 'address2'],
    ['ktp', 'npwppersonal', 'nibcompany', 'npwpcompany', 'deed', 'establishment'],
    ['bankcountry', 'bankname', 'bankbranch', 'bankaccountname', 'bankaccountnumber'],
    ['password', 'password_confirmation', 'contract_agree'],
    ['signature', 'stampfee_agree', 'declaration'],
];

const labels = {
    firstname: 'Nama depan', email: 'Alamat email', phone: 'Nomor telepon', ktp_num: 'Nomor KTP', companyname: 'Nama perusahaan', position: 'Jabatan',
    nibcompany_num: 'NIB', npwpcompany_num: 'NPWP perusahaan', npwppersonal_num: 'NPWP pribadi', country: 'Negara', address1: 'Alamat', zip: 'Kode pos',
    provinceid: 'Provinsi', cityid: 'Kabupaten/Kota', districtid: 'Kecamatan', villageid: 'Kelurahan', state: 'Provinsi/negara bagian', city: 'Kota',
    bankcountry: 'Negara bank', bankname: 'Nama bank', bankbranch: 'Cabang bank', bankaccountname: 'Nama pemilik rekening', bankaccountnumber: 'Nomor rekening',
    password: 'Password', password_confirmation: 'Konfirmasi password',
};
function requiredKeys(index) {
    if (index === 1) return ['firstname', 'email', 'phone', 'ktp_num', ...(isCompany.value ? ['companyname', 'position', 'nibcompany_num', 'npwpcompany_num'] : ['npwppersonal_num'])];
    if (index === 2) return ['country', 'address1', 'zip', ...(form.country === 'ID' ? ['provinceid', 'cityid', 'districtid', 'villageid'] : ['state', 'city'])];
    if (index === 4) return ['bankcountry', 'bankname', 'bankbranch', 'bankaccountname', 'bankaccountnumber'];
    if (index === 5) return ['password', 'password_confirmation'];
    return [];
}
function formatError(key) {
    const value = form[key];
    if (key === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) return 'Format email belum benar, contoh: nama@email.com.';
    if (key === 'email' && value.length > 50) return 'Email maksimal 50 karakter.';
    if (key === 'phone') return phoneWarning.value || (/^\+\d{8,19}$/.test(value) ? '' : 'Nomor telepon berisi 8 sampai 19 angka, contoh: +6281234567890.');
    if (key === 'password' && value.length < 8) return 'Kata sandi minimal 8 karakter.';
    if (key === 'password_confirmation' && value !== form.password) return 'Konfirmasi kata sandi harus sama.';
    return '';
}
function fileError(key, label) {
    const file = files[key];
    if (!file) return `${label} wajib diunggah.`;
    const pdf = ['nibcompany', 'deed', 'establishment'].includes(key);
    if (!(pdf ? /\.(jpe?g|png|pdf)$/i : /\.(jpe?g|png)$/i).test(file.name)) return pdf ? 'Hanya JPG, PNG, atau PDF yang boleh diunggah.' : 'Hanya gambar JPG atau PNG yang boleh diunggah.';
    return file.size > 5 * 1024 * 1024 ? 'Ukuran berkas melebihi 5 MB.' : '';
}
function validateCurrentStep() {
    clearErrors();
    const found = {};
    const add = (key, message) => { if (message) found[key] ??= [message]; };

    if (step.value === 0 && !form.registrationtype) add('registrationtype', 'Pilih jenis akun.');
    for (const key of requiredKeys(step.value)) add(key, String(form[key]).trim() ? formatError(key) : `${labels[key]} wajib diisi.`);
    if (step.value === 3) for (const [key, label] of documents.value) add(key, fileError(key, label));
    if (step.value === 5 && !form.contract_agree) add('contract_agree', 'Setujui syarat dan ketentuan untuk melanjutkan.');
    if (step.value === 6) {
        if (!signed.value) add('signature', 'Tanda tangan wajib diisi.');
        if (!form.stampfee_agree) add('stampfee_agree', 'Persetujuan biaya eMeterai wajib dicentang.');
        if (!form.declaration) add('declaration', 'Centang pernyataan kebenaran data.');
    }
    errors.value = found;
    if (Object.keys(found).length) { generalError.value = 'Periksa isian yang ditandai.'; focusInvalid(); return false; }
    return true;
}
function focusInvalid() { nextTick(() => document.querySelector('.sf-register .invalid input, .sf-register .invalid select')?.focus()); }

const strength = computed(() => {
    const p = form.password;
    if (!p) return { level: 0, text: '' };
    const kinds = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter(r => r.test(p)).length;
    if (p.length < 8 || kinds < 2) return { level: 1, text: 'Lemah' };
    return p.length >= 12 && kinds >= 3 ? { level: 3, text: 'Kuat' } : { level: 2, text: 'Sedang' };
});

const nameOf = (list, id) => list.find(item => String(item.id) === String(id))?.name || '';
const review = computed(() => [
    [0, 'Jenis Akun', [['Tipe', isCompany.value ? 'Perusahaan' : 'Individu']]],
    [1, 'Informasi Kontak', [
        ...(isCompany.value ? [['Perusahaan', form.companyname], ['Jabatan', positions.find(p => p[0] === form.position)?.[1]], ['NIB', form.nibcompany_num], ['NPWP perusahaan', form.npwpcompany_num]] : []),
        ['Nama', `${form.firstname} ${form.lastname}`.trim()], ['Email', form.email], ['Telepon', form.phone], ['Nomor KTP', form.ktp_num],
        ...(isCompany.value ? [] : [['NPWP', form.npwppersonal_num]]),
    ]],
    [2, 'Informasi Alamat', [
        ['Negara', props.countries?.[form.country]],
        ['Wilayah', (form.country === 'ID'
            ? [nameOf(regions.villages, form.villageid), nameOf(regions.districts, form.districtid), nameOf(regions.cities, form.cityid), nameOf(regions.provinces, form.provinceid)]
            : [form.city, form.state]).filter(Boolean).join(', ')],
        ['Kode pos', form.zip], ['Alamat', [form.address1, form.address2].filter(Boolean).join(' / ')],
    ]],
    [3, 'Dokumen', documents.value.map(([key, label]) => [label, files[key]])],
    [4, 'Rekening Bank', [['Negara', props.countries?.[form.bankcountry]], ['Bank', `${form.bankname} ${form.bankbranch}`.trim()], ['Pemilik', form.bankaccountname], ['Nomor', form.bankaccountnumber]]],
    [5, 'Keamanan', [['Kata sandi', form.password ? '••••••••' : ''], ['Syarat dan ketentuan', form.contract_agree ? 'Disetujui' : 'Belum']]],
]);
const identityKeys = ['email', 'ktp_num', 'npwppersonal_num', 'npwpcompany_num', 'nibcompany_num'];
const checked = new Map(); // type|field|value -> messages, so typing pause and blur ask once
const timers = {};
// null means the check could not run (throttled or offline); submit checks again.
async function findTaken(keys) {
    try {
        const response = await fetch(props.checkUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': props.csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ registrationtype: form.registrationtype, ...Object.fromEntries(keys.map(key => [key, form[key].trim()])) }),
        });
        if (response.ok) return {};
        return response.status === 422 ? (await response.json()).errors || {} : null;
    } catch { return null; }
}
// Runs when typing pauses, when the user leaves the field and when the step opens.
async function checkField(key) {
    clearTimeout(timers[key]);
    const value = String(form[key]).trim();
    const message = !value ? (requiredKeys(step.value).includes(key) ? `${labels[key]} wajib diisi.` : '') : formatError(key);
    if (message) { errors.value = { ...errors.value, [key]: [message] }; return; }
    if (!value || !identityKeys.includes(key)) { delete errors.value[key]; return; }
    const id = `${form.registrationtype}|${key}|${value}`;
    if (!checked.has(id)) checked.set(id, findTaken([key]));
    const found = await checked.get(id);
    if (!found) { checked.delete(id); return; }
    if (String(form[key]).trim() !== value || step.value !== 1) return;
    if (found[key]) errors.value = { ...errors.value, [key]: found[key] };
    else delete errors.value[key];
}
// Every field reports its own mistake shortly after it is filled in.
const regionKeys = ['provinceid', 'cityid', 'districtid', 'villageid', 'zip'];
for (const key of Object.keys(labels)) {
    watch(() => form[key], value => {
        delete errors.value[key];
        clearTimeout(timers[key]);
        // Region lists are cleared by the form itself when a parent changes; that is not a user mistake.
        if (!value && regionKeys.includes(key) && form.country === 'ID') return;
        if (!value && key === 'bankname') return; // cleared by a bank country change; leaving the field still checks it
        timers[key] = setTimeout(() => checkField(key), 800);
        if (key === 'password' && form.password_confirmation) timers.password_confirmation = setTimeout(() => checkField('password_confirmation'), 800);
    });
}
async function identityIsFree() {
    busy.value = true;
    const found = await findTaken(identityKeys);
    busy.value = false;
    if (!found || !Object.keys(found).length) return true;
    errors.value = found;
    generalError.value = 'Periksa isian yang ditandai.';
    return false;
}
async function goTo(index) {
    if (index < 0 || index >= steps.length || busy.value) return;
    if (index > step.value && !validateCurrentStep()) return;
    if (step.value === 1 && index > 1 && !(await identityIsFree())) return;
    if (step.value === 6 && signed.value && signatureCanvas.value) signatureData = signatureCanvas.value.toDataURL('image/png');
    Object.values(timers).forEach(clearTimeout);
    step.value = index;
    clearErrors();
    if (index === 6) nextTick(prepareCanvas);
    if (index === 1) identityKeys.filter(key => !(isCompany.value ? key === 'npwppersonal_num' : ['npwpcompany_num', 'nibcompany_num'].includes(key))).filter(key => form[key]).forEach(checkField);
    window.scrollTo({ top: 0 });
    nextTick(() => document.querySelector('.rg-stephead h2')?.focus({ preventScroll: true }));
}
function prepareCanvas() {
    const canvas = signatureCanvas.value;
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.strokeStyle = '#17202b'; ctx.lineWidth = 8; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
    signed.value = false;
    if (signatureData) {
        const image = new Image();
        image.onload = () => { ctx.drawImage(image, 0, 0, canvas.width, canvas.height); signed.value = true; };
        image.src = signatureData;
    }
}
function pointerPosition(event) {
    const rect = signatureCanvas.value.getBoundingClientRect();
    return { x: (event.clientX - rect.left) * signatureCanvas.value.width / rect.width, y: (event.clientY - rect.top) * signatureCanvas.value.height / rect.height };
}
// Curves run through the midpoints of the pointer samples, so the stroke has no corners.
let lastPoint, lastMid;
function startDraw(event) {
    drawing = true; signatureCanvas.value.setPointerCapture(event.pointerId);
    const canvas = signatureCanvas.value;
    // About 4 screen pixels at any canvas size, and never faint in the saved image.
    canvas.getContext('2d').lineWidth = Math.min(14, Math.max(8, 4 * canvas.width / (canvas.clientWidth || canvas.width)));
    lastPoint = lastMid = pointerPosition(event);
}
function draw(event) {
    if (!drawing) return;
    const ctx = signatureCanvas.value.getContext('2d');
    const samples = event.getCoalescedEvents?.() || [];
    ctx.beginPath(); ctx.moveTo(lastMid.x, lastMid.y);
    for (const sample of samples.length ? samples : [event]) {
        const point = pointerPosition(sample);
        lastMid = { x: (lastPoint.x + point.x) / 2, y: (lastPoint.y + point.y) / 2 };
        ctx.quadraticCurveTo(lastPoint.x, lastPoint.y, lastMid.x, lastMid.y);
        lastPoint = point;
    }
    ctx.stroke(); signed.value = true;
}
function endDraw() {
    if (!drawing) return;
    drawing = false;
    if (!signed.value) return;
    const ctx = signatureCanvas.value.getContext('2d');
    ctx.beginPath(); ctx.moveTo(lastMid.x, lastMid.y); ctx.lineTo(lastPoint.x, lastPoint.y); ctx.stroke();
    signatureData = signatureCanvas.value.toDataURL('image/png'); keepDraft();
}
function clearSignature() { signatureData = null; prepareCanvas(); keepDraft(); }
function uploadSignature(event) {
    const file = event.target.files?.[0]; if (!file) return;
    event.target.value = ''; // the same photo can be picked again
    if (!file.type.startsWith('image/')) { generalError.value = 'Tanda tangan unggahan harus berupa gambar JPG atau PNG.'; return; }
    const img = new Image(); const url = URL.createObjectURL(file);
    img.onload = () => {
        URL.revokeObjectURL(url);
        const scale = Math.min(1, 1600 / Math.max(img.width, img.height));
        const work = document.createElement('canvas');
        work.width = Math.max(1, Math.round(img.width * scale)); work.height = Math.max(1, Math.round(img.height * scale));
        const pen = work.getContext('2d', { willReadFrequently: true });
        pen.fillStyle = '#fff'; pen.fillRect(0, 0, work.width, work.height); // transparent images count as white paper
        pen.drawImage(img, 0, 0, work.width, work.height);
        const found = extractInk(pen.getImageData(0, 0, work.width, work.height).data, work.width, work.height);
        if (!found) { generalError.value = 'Tanda tangan tidak terdeteksi. Gunakan foto tanda tangan gelap di kertas terang.'; return; }
        generalError.value = '';
        pen.putImageData(new ImageData(found.ink, work.width, work.height), 0, 0);
        signatureData = null;
        prepareCanvas();
        const canvas = signatureCanvas.value; const { box } = found;
        const ratio = Math.min((canvas.width - 80) / box.width, (canvas.height - 40) / box.height);
        const width = box.width * ratio, height = box.height * ratio;
        canvas.getContext('2d').drawImage(work, box.x, box.y, box.width, box.height, (canvas.width - width) / 2, (canvas.height - height) / 2, width, height);
        signed.value = true; delete errors.value.signature;
        signatureData = canvas.toDataURL('image/png'); keepDraft();
        canvas.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };
    img.onerror = () => { generalError.value = 'Gambar tanda tangan tidak dapat dibaca.'; URL.revokeObjectURL(url); };
    img.src = url;
}
async function submit() {
    if (!validateCurrentStep() || busy.value) return;
    busy.value = true;
    try {
        const body = new FormData();
        for (const [key, value] of Object.entries(form)) if (!['contract_agree', 'stampfee_agree', 'declaration'].includes(key)) body.append(key, value ?? '');
        for (const [key] of documents.value) if (files[key]) body.append(key, files[key]);
        body.append('signature', signatureCanvas.value.toDataURL('image/png'));
        const response = await fetch(props.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': props.csrf, Accept: 'application/json' }, body, credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok) {
            const fields = result.errors && !Array.isArray(result.errors) && typeof result.errors === 'object' ? result.errors : null;
            if (!fields) {
                // Only the 422 messages are written for users; a 500 carries a raw exception.
                generalError.value = response.status === 422 && Array.isArray(result.errors) ? result.errors.join(' ')
                    : response.status === 419 ? 'Sesi halaman sudah kedaluwarsa. Muat ulang halaman.'
                    : response.status === 429 ? 'Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.'
                    : 'Pendaftaran gagal diproses. Coba lagi beberapa saat.';
                return;
            }
            const target = fieldSteps.findIndex(keys => keys.some(key => fields[key]));
            if (target >= 0 && target !== step.value) { signatureData = signatureCanvas.value.toDataURL('image/png'); step.value = target; }
            errors.value = fields;
            generalError.value = 'Periksa isian yang ditandai.';
            focusInvalid();
            return;
        }
        done.value = true;
        clearDraft();
        setTimeout(() => window.location.assign(props.pendingUrl), 1500);
    } catch { generalError.value = 'Pendaftaran belum terkirim. Periksa koneksi lalu coba lagi.'; }
    finally { busy.value = done.value; }
}
</script>

<template>
    <main class="sf-register" :style="{ '--studio-image': `url('${studioUrl}')` }">
        <aside class="sf-register__rail">
            <a :href="loginUrl" class="sf-register__logo"><img :src="logoUrl" alt="SoundFresh"><span>Aggregator</span></a>
            <div class="rg-pitch">
                <h2>Gabung di <span>Soundfresh</span></h2>
                <p>Distribusikan musikmu ke 100+ platform digital di dunia, kelola katalog, dan dapatkan royalti secara transparan.</p>
            </div>
            <ul class="rg-features">
                <li v-for="[icon, title, text] in features" :key="title"><span class="material-icons-outlined" aria-hidden="true">{{ icon }}</span><span><strong>{{ title }}</strong><small>{{ text }}</small></span></li>
            </ul>
        </aside>

        <section class="sf-register__main">
            <header class="rg-head">
                <div><h1>Buat Akun Soundfresh</h1><p>Mulai perjalanan musikmu bersama Soundfresh Aggregator.</p></div>
                <div class="sf-register__top">Sudah punya akun? <a :href="loginUrl">Masuk</a></div>
            </header>
            <div class="rg-progress-head"><strong>Langkah {{ step + 1 }} dari 7</strong><span>{{ Math.round(step / 7 * 100) }}%</span></div>
            <div class="sf-register__progress" role="progressbar" :aria-valuenow="step + 1" aria-valuemin="1" aria-valuemax="7" aria-label="Kemajuan pendaftaran">
                <span v-for="index in 7" :key="index" :class="{ active: index <= step + 1, now: index === step + 1 }"></span>
            </div>

            <div class="rg-columns">
            <nav aria-label="Tahap pendaftaran">
                <ol>
                    <li v-for="(label, index) in steps" :key="label" :class="{ current: index === step, done: index < step }" :aria-current="index === step ? 'step' : undefined">
                        <span><i v-if="index < step" class="material-icons-outlined" aria-label="Selesai">check</i><template v-else>{{ index + 1 }}</template></span>{{ label }}
                        <button v-if="index !== step && index <= reached && !done" type="button" class="rg-jump" :disabled="busy" :aria-label="`Buka langkah ${label}`" @click="goTo(index)"></button>
                    </li>
                </ol>
            </nav>
            <div v-if="done" class="rg-success" role="status">
                <span class="material-icons-outlined" aria-hidden="true">check_circle</span>
                <h2>Pendaftaran terkirim</h2>
                <p>Akunmu sedang menunggu verifikasi. Membuka halaman status…</p>
            </div>

            <form v-else class="sf-register__form" novalidate @submit.prevent="step < 6 ? goTo(step + 1) : submit()">
                <div class="sf-register__body">
                    <div class="rg-stephead">
                        <span class="material-icons-outlined" aria-hidden="true">{{ ['person_add_alt', 'contact_mail', 'location_on', 'description', 'account_balance', 'lock', 'fact_check'][step] }}</span>
                        <div><h2 id="rg-type" tabindex="-1">{{ step ? titles[step] : 'Pilih Jenis Akun' }}</h2><p>{{ step ? descriptions[step] : 'Tentukan tipe akun yang paling sesuai dengan kebutuhanmu.' }}</p></div>
                    </div>
                    <div v-if="generalError" class="sf-register__error" role="alert">
                        <strong>{{ generalError }}</strong>
                        <ul v-if="Object.keys(errors).length"><li v-for="(messages, key) in errors" :key="key">{{ Array.isArray(messages) ? messages[0] : messages }}</li></ul>
                    </div>

                    <Transition name="rg-step" mode="out-in">
                        <div :key="step">
                            <div v-if="step === 0" class="rg-card">
                                <div class="sf-register__choices" role="radiogroup" aria-labelledby="rg-type">
                                    <label v-for="[value, icon, title, text] in [['personal', 'person_outline', 'Individu', 'Untuk musisi, solois, atau kreator independen.'], ['company', 'business', 'Perusahaan', 'Untuk label, manajemen, atau badan usaha.']]" :key="value" :class="{ selected: form.registrationtype === value }">
                                        <input v-model="form.registrationtype" type="radio" name="registrationtype" :value="value" @change="clearErrors">
                                        <span class="material-icons-outlined" aria-hidden="true">{{ icon }}</span>
                                        <span><strong>{{ title }}</strong><small>{{ text }}</small></span>
                                    </label>
                                </div>
                                <div class="sf-register__info"><span class="material-icons-outlined" aria-hidden="true">info</span>Kamu dapat melengkapi data berikutnya setelah memilih jenis akun.</div>
                            </div>

                            <div v-else-if="step === 1" class="rg-card sf-register__grid">
                                <Field v-model="form.firstname" @blur="checkField('firstname')" :label="isCompany ? 'Nama depan penanggung jawab' : 'Nama depan'" :error="errorFor('firstname')" icon="person_outline" autocomplete="given-name" />
                                <Field v-model="form.lastname" @blur="checkField('lastname')" :label="isCompany ? 'Nama belakang penanggung jawab' : 'Nama belakang'" :error="errorFor('lastname')" icon="person_outline" autocomplete="family-name" />
                                <Field v-model="form.email" @blur="checkField('email')" type="email" :label="isCompany ? 'Alamat email perusahaan' : 'Alamat email'" :error="errorFor('email')" icon="mail" autocomplete="email" />
                                <Field v-model="form.phone" @blur="checkField('phone')" type="tel" inputmode="tel" maxlength="20" label="Nomor telepon" :error="errorFor('phone') || phoneWarning" hint="Kode negara lalu nomor tanpa 0. Indonesia: +62." icon="call" autocomplete="tel" placeholder="+6281234567890" />
                                <template v-if="isCompany">
                                    <Field v-model="form.companyname" @blur="checkField('companyname')" label="Nama perusahaan" :error="errorFor('companyname')" icon="business" autocomplete="organization" />
                                    <Field v-model="form.position" @blur="checkField('position')" label="Jabatan penanggung jawab" :error="errorFor('position')" :options="positions" placeholder="Pilih jabatan" icon="badge" />
                                </template>
                                <Field v-model="form.ktp_num" @blur="checkField('ktp_num')" :label="isCompany ? 'Nomor KTP penanggung jawab' : 'Nomor KTP'" :error="errorFor('ktp_num')" icon="badge" inputmode="numeric" maxlength="50" />
                                <Field v-if="!isCompany" v-model="form.npwppersonal_num" @blur="checkField('npwppersonal_num')" label="Nomor NPWP pribadi" :error="errorFor('npwppersonal_num')" icon="receipt_long" maxlength="50" />
                                <template v-else>
                                    <Field v-model="form.nibcompany_num" @blur="checkField('nibcompany_num')" label="NIB" :error="errorFor('nibcompany_num')" icon="receipt_long" maxlength="50" />
                                    <Field v-model="form.npwpcompany_num" @blur="checkField('npwpcompany_num')" label="NPWP perusahaan" :error="errorFor('npwpcompany_num')" icon="receipt_long" maxlength="50" />
                                </template>
                            </div>

                            <div v-else-if="step === 2" class="rg-card sf-register__grid">
                                <Field v-model="form.country" @blur="checkField('country')" label="Negara" :error="errorFor('country')" :options="sortedCountries" placeholder="Pilih negara" />
                                <template v-if="form.country === 'ID'">
                                    <Field v-model="form.provinceid" @blur="checkField('provinceid')" label="Provinsi" :error="errorFor('provinceid')" :options="regions.provinces.map(r => [r.id, r.name])" placeholder="Pilih provinsi" @change="regionChange(1)" />
                                    <Field v-model="form.cityid" @blur="checkField('cityid')" label="Kota/Kabupaten" :error="errorFor('cityid')" :options="regions.cities.map(r => [r.id, r.name])" placeholder="Pilih kota/kabupaten" :disabled="!form.provinceid" @change="regionChange(2)" />
                                    <Field v-model="form.districtid" @blur="checkField('districtid')" label="Kecamatan" :error="errorFor('districtid')" :options="regions.districts.map(r => [r.id, r.name])" placeholder="Pilih kecamatan" :disabled="!form.cityid" @change="regionChange(3)" />
                                    <Field v-model="form.villageid" @blur="checkField('villageid')" label="Kelurahan/Desa" :error="errorFor('villageid')" :options="regions.villages.map(r => [r.id, r.name])" placeholder="Pilih kelurahan/desa" :disabled="!form.districtid" @change="regionChange(4)" />
                                    <Field v-model="form.zip" @blur="checkField('zip')" label="Kode pos" :error="errorFor('zip')" :options="regions.postcodes.map(r => [String(r.id), r.name])" placeholder="Pilih kode pos" :disabled="!form.villageid" />
                                </template>
                                <template v-else>
                                    <Field v-model="form.state" @blur="checkField('state')" label="Provinsi/negara bagian" :error="errorFor('state')" />
                                    <Field v-model="form.city" @blur="checkField('city')" label="Kota" :error="errorFor('city')" />
                                    <Field v-model="form.zip" @blur="checkField('zip')" label="Kode pos" :error="errorFor('zip')" autocomplete="postal-code" />
                                </template>
                                <Field v-model="form.address1" @blur="checkField('address1')" wide :label="isCompany ? 'Alamat perusahaan' : 'Alamat lengkap'" :error="errorFor('address1')" icon="location_on" autocomplete="street-address" maxlength="255" />
                                <Field v-model="form.address2" @blur="checkField('address2')" wide :label="isCompany ? 'Alamat kantor (opsional, jika berbeda)' : 'Alamat tambahan (opsional)'" :error="errorFor('address2')" icon="location_on" maxlength="255" />
                            </div>

                            <div v-else-if="step === 3" class="rg-uploads">
                                <UploadCard v-for="[key, label] in documents" :key="key" :pdf="['nibcompany', 'deed', 'establishment'].includes(key)" :label="label" :file="files[key]" :error="errorFor(key)" @select="file => setFile(key, file)" />
                            </div>

                            <div v-else-if="step === 4">
                                <div class="rg-card sf-register__grid">
                                    <Field v-model="form.bankcountry" @blur="checkField('bankcountry')" wide label="Negara bank" :error="errorFor('bankcountry')" :options="sortedCountries" placeholder="Pilih negara bank" icon="public" />
                                    <BankSelect v-if="form.bankcountry === 'ID'" v-model="form.bankname" @blur="checkField('bankname')" :error="errorFor('bankname')" />
                                    <Field v-else v-model="form.bankname" @blur="checkField('bankname')" label="Nama bank" :error="errorFor('bankname')" icon="account_balance" maxlength="100" />
                                    <Field v-model="form.bankaccountnumber" @blur="checkField('bankaccountnumber')" label="Nomor rekening" :error="errorFor('bankaccountnumber')" icon="pin" inputmode="numeric" maxlength="50" />
                                    <Field v-model="form.bankaccountname" @blur="checkField('bankaccountname')" label="Nama pemilik rekening" :error="errorFor('bankaccountname')" icon="person_outline" maxlength="100" />
                                    <Field v-model="form.bankbranch" @blur="checkField('bankbranch')" label="Cabang bank" :error="errorFor('bankbranch')" icon="store" maxlength="100" />
                                </div>
                                <div v-if="form.bankname && form.bankaccountnumber && form.bankaccountname" class="rg-bank" aria-label="Pratinjau rekening">
                                    <span class="material-icons-outlined" aria-hidden="true">account_balance</span>
                                    <strong>{{ form.bankname }}</strong><b>{{ form.bankaccountnumber }}</b><small>a.n. {{ form.bankaccountname }}</small>
                                </div>
                                <div class="sf-register__info"><span class="material-icons-outlined" aria-hidden="true">info</span>Rekening ini digunakan untuk pembayaran royalti. Tidak ada transaksi yang diproses saat pendaftaran.</div>
                            </div>

                            <div v-else-if="step === 5" class="rg-card sf-register__grid">
                                <Field v-model="form.password" @blur="checkField('password')" type="password" label="Password" :error="errorFor('password')" hint="Minimal 8 karakter." icon="lock" autocomplete="new-password" />
                                <Field v-model="form.password_confirmation" @blur="checkField('password_confirmation')" type="password" label="Konfirmasi password" :error="errorFor('password_confirmation')" icon="lock" autocomplete="new-password" />
                                <div class="rg-strength wide" :data-level="strength.level" role="status">
                                    <i></i><i></i><i></i><span>{{ strength.text ? `Kekuatan: ${strength.text}` : 'Gunakan huruf besar, angka, dan simbol agar lebih kuat.' }}</span>
                                </div>
                                <label class="sf-register__check wide" :class="{ invalid: errorFor('contract_agree') }"><input v-model="form.contract_agree" type="checkbox" role="switch">
                                    <span>Saya menyetujui <button type="button" class="rg-link" aria-haspopup="dialog" @click="termsDialog.showModal()">Syarat dan Ketentuan serta Kebijakan Privasi</button> Soundfresh.</span></label>
                            </div>

                            <div v-else class="sf-register__review">
                                <div class="rg-summary">
                                    <section v-for="[target, title, rows] in review" :key="title">
                                        <header><h2>{{ title }}</h2><button type="button" :aria-label="`Ubah ${title}`" @click="goTo(target)">Ubah</button></header>
                                        <dl><template v-for="[name, value] in rows" :key="name"><dt>{{ name }}</dt><dd><DocThumb v-if="value?.size" :file="value" :label="name" /><template v-else>{{ value || '-' }}</template></dd></template></dl>
                                    </section>
                                </div>
                                <div class="rg-card">
                                    <details><summary>Baca syarat dan ketentuan</summary><iframe :src="termsUrl" title="Syarat dan ketentuan SoundFresh" loading="lazy"></iframe></details>
                                    <h2>Tanda tangan kontrak</h2><p>Tandatangani pada bidang putih atau unggah gambar tanda tangan.</p>
                                    <canvas ref="signatureCanvas" width="1200" height="380" aria-label="Bidang tanda tangan" @pointerdown="startDraw" @pointermove="draw" @pointerup="endDraw" @pointercancel="endDraw"></canvas>
                                    <div class="sf-register__signature-actions"><button type="button" @click="clearSignature">Hapus tanda tangan</button><label>Unggah tanda tangan <input type="file" accept="image/png,image/jpeg" @change="uploadSignature"></label></div>
                                    <label class="sf-register__check"><input v-model="form.stampfee_agree" type="checkbox" role="switch"><span>Saya bersedia menanggung biaya eMeterai.</span></label>
                                    <label class="sf-register__check"><input v-model="form.declaration" type="checkbox" role="switch"><span>Saya menyatakan bahwa informasi yang diberikan adalah benar.</span></label>
                                </div>
                            </div>
                        </div>
                    </Transition>
                </div>

                <div class="sf-register__actions">
                    <button v-if="step > 0" type="button" class="secondary" :disabled="busy" @click="goTo(step - 1)"><span class="material-icons-outlined" aria-hidden="true">arrow_back</span>Kembali</button>
                    <p class="sf-register__action-note"><span class="material-icons-outlined" aria-hidden="true">verified_user</span>Data kamu aman & terlindungi</p>
                    <button type="submit" class="primary" :disabled="busy || !form.registrationtype">{{ step < 6 ? 'Lanjutkan' : busy ? 'Mengirim…' : 'Kirim Pendaftaran' }}<span class="material-icons-outlined" aria-hidden="true">arrow_forward</span></button>
                </div>
            </form>
            </div>
        </section>
        <!-- A click on the backdrop lands on the dialog itself. -->
        <dialog ref="termsDialog" class="rg-modal rg-terms" aria-label="Syarat dan ketentuan" @click.self="termsDialog.close()">
            <header><strong>Syarat dan Ketentuan</strong><button type="button" aria-label="Tutup" @click="termsDialog.close()"><span class="material-icons-outlined" aria-hidden="true">close</span></button></header>
            <iframe :src="termsUrl" title="Syarat dan ketentuan SoundFresh" loading="lazy"></iframe>
        </dialog>
    </main>
</template>
