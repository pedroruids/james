import { useEffect, useMemo, useRef } from 'react';
import type { KeyboardEvent, PointerEvent } from 'react';
import { legColors } from '@/lib/itinerary';
import { publishHoverPoint } from '@/lib/map-hover';
import {
    cutRange,
    markName,
    sampleAt,
    stageColor,
    totalDistance,
} from '@/lib/stage-split';
import type { StageCut, TrackSample } from '@/lib/stage-split';
import { cn } from '@/lib/utils';

const WIDTH = 1000;
const HEIGHT = 160;
const TOP = 12;
const POINTS = 800;

type Props = {
    samples: TrackSample[];
    cuts: StageCut[];
    hasElevation: boolean;
    minStage: number;
    /** Bocados (m) que já ficam para lá da bateria. */
    withoutBattery?: [number, number][];
    onMove: (index: number, distance: number) => void;
};

/**
 * Altimetria do trilho todo com uma cor por etapa e uma pega em cada fim de
 * etapa: arrasta-se, ou usam-se as setas do teclado (100 m; com Shift, 1 km).
 */
export function SplitProfile({
    samples,
    cuts,
    hasElevation,
    minStage,
    withoutBattery = [],
    onMove,
}: Props) {
    const frame = useRef<HTMLDivElement>(null);
    const total = totalDistance(samples);
    const { area, min, max } = useMemo(
        () => buildArea(samples, hasElevation),
        [samples, hasElevation],
    );
    const ends = [0, ...cuts.map((c) => c.distance_m), total];

    useEffect(() => () => publishHoverPoint(null), []);

    const distanceAt = (clientX: number) => {
        const rect = frame.current!.getBoundingClientRect();
        const ratio = (clientX - rect.left) / rect.width;

        return Math.min(1, Math.max(0, ratio)) * total;
    };

    const move = (index: number, distance: number) => {
        if (cuts[index].fixed) {
            return;
        }

        const [from, to] = cutRange(cuts, index, total, minStage);
        onMove(index, Math.min(to, Math.max(from, distance)));
    };

    const onHover = (event: PointerEvent) => {
        const [lon, lat] = sampleAt(samples, distanceAt(event.clientX));
        publishHoverPoint([lon, lat]);
    };

    const onKeyDown = (event: KeyboardEvent, index: number) => {
        const direction = { ArrowLeft: -1, ArrowRight: 1 }[event.key];

        if (direction) {
            event.preventDefault();
            move(
                index,
                cuts[index].distance_m +
                    direction * (event.shiftKey ? 1000 : 100),
            );
        }
    };

    return (
        <figure className="space-y-1">
            <div
                ref={frame}
                className="relative h-36 w-full touch-pan-y"
                onPointerMove={onHover}
                onPointerLeave={() => publishHoverPoint(null)}
            >
                <svg
                    viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
                    className="h-full w-full"
                    preserveAspectRatio="none"
                    role="img"
                    aria-label="Altimetria do trilho, dividida em etapas"
                >
                    <defs>
                        {ends.slice(1).map((end, i) => (
                            <clipPath key={i} id={`stage-clip-${i}`}>
                                <rect
                                    x={(ends[i] / total) * WIDTH}
                                    y={0}
                                    width={((end - ends[i]) / total) * WIDTH}
                                    height={HEIGHT}
                                />
                            </clipPath>
                        ))}
                        <clipPath id="stage-clip-battery">
                            {withoutBattery.map(([from, to], i) => (
                                <rect
                                    key={i}
                                    x={(from / total) * WIDTH}
                                    y={0}
                                    width={((to - from) / total) * WIDTH}
                                    height={HEIGHT}
                                />
                            ))}
                        </clipPath>
                    </defs>
                    {ends.slice(1).map((_, i) => (
                        <path
                            key={i}
                            d={area}
                            fill={stageColor(i)}
                            clipPath={`url(#stage-clip-${i})`}
                        />
                    ))}
                    {withoutBattery.length > 0 && (
                        <path
                            d={area}
                            fill={legColors.optional}
                            clipPath="url(#stage-clip-battery)"
                        />
                    )}
                </svg>
                {cuts.map((cut, i) => (
                    <div
                        key={i}
                        role="slider"
                        tabIndex={cut.fixed ? -1 : 0}
                        aria-disabled={cut.fixed}
                        aria-label={`Fim do dia ${i + 1}`}
                        aria-valuemin={0}
                        aria-valuemax={Math.round(total)}
                        aria-valuenow={Math.round(cut.distance_m)}
                        aria-valuetext={markName(cut.distance_m)}
                        className={cn(
                            'group absolute inset-y-0 w-6 -translate-x-1/2 touch-none focus:outline-none',
                            !cut.fixed && 'cursor-ew-resize',
                        )}
                        style={{ left: `${(cut.distance_m / total) * 100}%` }}
                        onPointerDown={(event) => {
                            event.currentTarget.setPointerCapture(
                                event.pointerId,
                            );
                        }}
                        onPointerMove={(event) => {
                            if (
                                event.currentTarget.hasPointerCapture(
                                    event.pointerId,
                                )
                            ) {
                                move(i, distanceAt(event.clientX));
                            }
                        }}
                        onKeyDown={(event) => onKeyDown(event, i)}
                    >
                        <span className="absolute inset-y-0 left-1/2 w-0.5 -translate-x-1/2 bg-caminho" />
                        <span className="absolute top-0 left-1/2 flex size-5 -translate-x-1/2 items-center justify-center rounded-full bg-caminho text-[11px] font-bold text-[#17211b] shadow group-focus-visible:ring-2 group-focus-visible:ring-forest">
                            {i + 1}
                        </span>
                    </div>
                ))}
            </div>
            <figcaption className="flex justify-between text-xs text-muted-foreground">
                <span>0 km</span>
                <span>
                    {hasElevation
                        ? `mín. ${Math.round(min)} m · máx. ${Math.round(max)} m`
                        : 'Este trilho não tem altitude: os dias são divididos só pela distância.'}
                </span>
                <span>{markName(total).replace('km ', '')} km</span>
            </figcaption>
        </figure>
    );
}

function buildArea(samples: TrackSample[], hasElevation: boolean) {
    const total = totalDistance(samples);

    if (!hasElevation) {
        return {
            area: `M0,${HEIGHT / 2} H${WIDTH} V${HEIGHT} H0 Z`,
            min: 0,
            max: 0,
        };
    }

    let min = Infinity;
    let max = -Infinity;

    for (const sample of samples) {
        min = Math.min(min, sample[2] ?? min);
        max = Math.max(max, sample[2] ?? max);
    }

    const range = Math.max(max - min, 10);
    const step = Math.max(1, Math.floor(samples.length / POINTS));
    const line = samples
        .filter((_, i) => i % step === 0 || i === samples.length - 1)
        .map((sample) => {
            const x = (sample[3] / total) * WIDTH;
            const height =
                (((sample[2] ?? min) - min) / range) * (HEIGHT - TOP - 24);

            return `${x.toFixed(1)},${(HEIGHT - 12 - height).toFixed(1)}`;
        })
        .join(' L');

    return { area: `M0,${HEIGHT} L${line} L${WIDTH},${HEIGHT} Z`, min, max };
}
