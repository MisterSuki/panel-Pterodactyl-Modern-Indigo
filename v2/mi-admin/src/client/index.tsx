import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import OverviewPanels from './OverviewPanels';
import UpdateCard from './UpdateCard';

export default definePterodactylExtension({
    setup({ slots }) {
        slots.register('panel.overview.before', UpdateCard);
        slots.register('panel.overview.after', OverviewPanels);
    },
});
