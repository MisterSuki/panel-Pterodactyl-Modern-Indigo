import { useEffect } from 'react';
import { ping } from '../api';

/** Tells the panel which page is open, every half minute while the tab is visible ("Actifs maintenant"). */
export default function Heartbeat() {
    useEffect(() => {
        let last = '';
        let at = 0;
        const tell = () => {
            if (document.visibilityState !== 'visible') return;
            const path = window.location.pathname;
            if (path === last && Date.now() - at < 30_000) return;
            last = path;
            at = Date.now();
            ping(path).catch(() => undefined);
        };
        tell();
        const timer = window.setInterval(tell, 5_000);
        document.addEventListener('visibilitychange', tell);
        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', tell);
        };
    }, []);

    return null;
}
