import Alpine from 'alpinejs';
import { dashboard, multiSelect } from './dashboard';

window.Alpine = Alpine;

Alpine.data('dashboard', dashboard);
Alpine.data('multiSelect', multiSelect);

Alpine.start();
