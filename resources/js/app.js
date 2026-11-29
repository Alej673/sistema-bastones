import Alpine from 'alpinejs';
import { initInicio } from './admin/inicio';
import { initConfiguraciones } from './admin/configuraciones';
import { initSolicitudesInbox } from './admin/solicitudes_inbox';

window.Alpine = Alpine;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    initInicio();
    initConfiguraciones();
    initSolicitudesInbox();
});
