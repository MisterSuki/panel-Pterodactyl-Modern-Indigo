import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { DICTIONARY_VERSION } from './dictionaryVersion';
import { AccountLanguage, LoginLanguage } from './LanguagePicker';
import { startTranslator, type Dictionary } from './translator';

export default definePterodactylExtension({
    setup({ slots }) {
        // The dictionary is a chunk of its own, loaded only when the panel is not in English.
        startTranslator(() => import('./fr.json').then((module) => module.default as Dictionary), DICTIONARY_VERSION);

        slots.register('account.overview.before', AccountLanguage);
        slots.register('auth.login.after', LoginLanguage);
    },
});
