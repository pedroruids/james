import { requireOptionalNativeModule } from 'expo';

import { climb, km } from '@/lib/format';
import { getSettings } from '@/lib/settings';

import { activeSeconds } from './accumulate';
import type { Activity } from './types';

/** Só existe no Android (`modules/recording-notice`); no iPhone o sistema mostra o seu indicador. */
const native = requireOptionalNativeModule<{
    show(title: string, text: string, startedAt: number): boolean;
    hide(): void;
}>('RecordingNotice');

let shown = '';

/** O texto lê-se no ecrã bloqueado, por isso não diz onde a pessoa anda. */
export function noticeText(activity: Activity): string {
    return `${km(activity.distance)} · ${climb(activity.gain)}`;
}

/** Atualiza o aviso; o tempo conta sozinho. Devolve false se o serviço ainda não arrancou. */
export function showNotice(activity: Activity): boolean {
    const text = noticeText(activity);
    // A começar há `activeSeconds`, para não contar as pausas.
    const key = `${activity.id}:${activity.resumedAt}:${activity.idleMs ?? 0}:${text}`;
    if (!native || key === shown) {
        return true;
    }

    const now = Date.now();
    try {
        if (!native.show('O james está a gravar', text, now - activeSeconds(activity, now, getSettings().autoPause) * 1000)) {
            return false;
        }
        shown = key;
    } catch (error) {
        // Um aviso que falha nunca pode parar a gravação.
        console.warn('Aviso:', error);
    }

    return true;
}

export function hideNotice(): void {
    shown = '';
    try {
        native?.hide();
    } catch (error) {
        console.warn('Aviso:', error);
    }
}
