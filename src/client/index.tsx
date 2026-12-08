import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import AllocationNames from './slots/AllocationNames';
import StartGate from './slots/StartGate';

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('mine', () => import('./screens/MySites'));
        screens.register('site', () => import('./screens/SiteScreen'));
        screens.register('admin', () => import('./screens/AdminSites'));
        screens.register('domain', () => import('./screens/DomainScreen'));
        screens.register('server-local', () => import('./screens/AdminServerLocal'));

        slots.register('server.network.before', AllocationNames);
        slots.register('server.console.before', StartGate);
    },
});
