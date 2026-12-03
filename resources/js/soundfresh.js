import { createApp } from 'vue';
import LoginForm from './vue/LoginForm.vue';
import AppEnhancements from './vue/AppEnhancements.vue';
import RegisterWizard from './vue/RegisterWizard.vue';
import { loadDraft } from './vue/register/draft.js';
import '../css/soundfresh-vue.css';
import '../css/register-vue.css';

const login = document.querySelector('[data-vue-login]');
if (login) {
    createApp(LoginForm, JSON.parse(login.dataset.vueLogin)).mount(login);
}

const app = document.querySelector('[data-vue-app]');
if (app) {
    createApp(AppEnhancements).mount(app);
}

const register = document.querySelector('[data-vue-register]');
if (register) {
    // The draft is decrypted first so the wizard starts with it instead of changing under the user.
    loadDraft().then(draft => createApp(RegisterWizard, { ...JSON.parse(register.dataset.vueRegister), draft }).mount(register));
}
