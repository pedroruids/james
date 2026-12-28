import type { Mode } from '@/lib/copilot';
import type { GpxPoint } from '@/lib/gpx';

export type RecordedPoint = GpxPoint;

/**
 * recording/paused: a decorrer. finished: parada, à espera do ecrã final.
 * pending: guardada no telemóvel, por enviar. (Depois de enviada, sai daqui.)
 */
export type ActivityStatus = 'recording' | 'paused' | 'finished' | 'pending';

/** `userId` de quem grava sem conta: ao guardar, fica de quem entrar. */
export const GUEST = 0;

/** Um dia de uma rota, para lá guardar o que se fez. */
export type RouteDay = { slug: string; route: string; legId: number; day: number | null; name: string; activityType?: string };

export type Activity = {
    /** Também é a referência que o servidor usa para não duplicar envios. */
    id: string;
    userId: number;
    status: ActivityStatus;
    name: string;
    activityType: string;
    visibility: 'public' | 'private';
    mode: Mode;
    startedAt: number;
    /** Milissegundos a gravar, sem as pausas, até `resumedAt`. */
    activeMs: number;
    resumedAt: number | null;
    segment: number;
    points: number;
    distance: number;
    gain: number;
    /** Altitude de referência para somar a subida sem o ruído do GPS. */
    elevationRef: number | null;
    last: { lat: number; lon: number; elevation: number | null; time: number } | null;
    /** A seguir um trilho: metros já percorridos nele. */
    following: boolean;
    along: number | null;
    /** Tempo parado durante a gravação, com a pausa automática ligada. */
    idleMs?: number;
    /** O dia da rota onde fica; null num trilho solto. */
    day?: RouteDay | null;
    /** Porque é que o servidor recusou o envio. */
    error: string | null;
};
