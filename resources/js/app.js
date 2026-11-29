import Alpine from 'alpinejs';
import { initInicio } from './admin/inicio';
import { initConfiguraciones } from './admin/configuraciones';
import { initSolicitudesInbox } from './admin/solicitudes_inbox';
import { initAuth } from './auth/auth';

window.Alpine = Alpine;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    initInicio();
    initConfiguraciones();
    initSolicitudesInbox();
    initAuth();
});
