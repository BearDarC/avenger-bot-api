import './bootstrap';
import {createApp} from 'vue';
import DarkMode from './components/DarkMode.vue';
import HeroManager from './components/HeroManager.vue';

const app = createApp({});
app.component('dark-mode', DarkMode);
app.component('hero-manager', HeroManager);

app.mount('#app');