// CSS imports
import './css/style.css';
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import 'overlayscrollbars/styles/overlayscrollbars.css';

// JS imports
import 'bootstrap';
import './stimulus_bootstrap.js';
import './js/functions.js';

// Symfony UX Chart.js (Stimulus controller)
import '@symfony/ux-chartjs';

import ApexCharts from 'apexcharts';
import { OverlayScrollbars } from 'overlayscrollbars';

document.addEventListener('DOMContentLoaded', () => {
    OverlayScrollbars(document.querySelectorAll('body'), { /* options */ });
});

console.log('Assets loaded! 🎉');
