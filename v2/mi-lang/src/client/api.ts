import { http } from '@pterodactyl/sdk';

export const CLIENT = '/api/client/extensions/mi-lang';

/** Saves the language of the account signed in. */
export async function saveLanguage(language: string): Promise<void> {
    await http.put(`${CLIENT}/language`, { language });
}
