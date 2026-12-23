import type { Mode } from '@/lib/copilot';
import type { GpxPoint } from '@/lib/gpx';

export type RecordedPoint = GpxPoint;

/**
 * recording/paused: a decorrer. finished: parada, à espera do ecrã final.
 * pending: guardada no telemóvel, por enviar. (Depois de enviada, sai daqui.)
 */
export type ActivityStatus = 'recording' | 'paused' | 'finished' | 'pending';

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
    /** Porque é que o servidor recusou o envio. */
    error: string | null;
};
