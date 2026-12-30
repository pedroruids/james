import { useEffect, useRef, useState } from 'react';

import { api } from './api';
import type { FollowRoute, Mode } from './copilot';
import { pointsAhead, rainText } from './rain';
import type { LngLat, RainAhead } from './types';

const EVERY_MS = 10 * 60_000;
/** Sem resposta (sem rede), tenta-se outra vez mais cedo. */
const RETRY_MS = 2 * 60_000;
/** Sem notícias novas, uma previsão destas já não serve. */
const EXPIRES_MIN = 30;

type Where = { position: LngLat | null; route: FollowRoute | null; along: number | null; mode: Mode };

/** Pergunta ao james se vem chuva, com o ecrã da gravação aberto. */
export function useRain(enabled: boolean, where: Where, now: number): { title: string; detail: string } | null {
    const [answer, setAnswer] = useState<{ rain: RainAhead; at: number } | null>(null);
    const latest = useRef(where);
    useEffect(() => {
        latest.current = where;
    });
    const ready = enabled && where.position !== null;

    useEffect(() => {
        if (!ready) {
            return;
        }

        let timer: ReturnType<typeof setTimeout>;
        let stopped = false;
        const ask = async () => {
            const { position, route, along, mode } = latest.current;
            let wait = RETRY_MS;
            if (position) {
                try {
                    const { data } = await api<{ data: RainAhead }>('weather/rain', {
                        method: 'POST', body: { points: pointsAhead(position, route, along, mode) },
                    });
                    if (!stopped && data.known) {
                        setAnswer({ rain: data, at: Date.now() });
                        wait = EVERY_MS;
                    }
                } catch {
                    // Sem rede não se diz nada: a gravação não depende disto.
                }
            }
            if (!stopped) {
                timer = setTimeout(() => void ask(), wait);
            }
        };
        void ask();

        return () => {
            stopped = true;
            clearTimeout(timer);
        };
    }, [ready]);

    const age = answer ? (now - answer.at) / 60_000 : 0;

    return enabled && answer && age < EXPIRES_MIN ? rainText(answer.rain, age) : null;
}
