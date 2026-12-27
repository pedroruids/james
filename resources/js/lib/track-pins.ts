import type { Map as MapLibreMap } from 'maplibre-gl';
import { ACTIVITY_TYPES, activityIcon } from '@/lib/activity-icons';
import { legColors } from '@/lib/itinerary';
import { selectionColor, selectionTextColor } from '@/lib/track-selection';

/** Desenha-se ao dobro do tamanho no ecrã, para ficar nítido. */
const RATIO = 2;
const PIN = 34;
const GROUP_HEIGHT = 30;
const GROUP_ICON = 20;
/** Num grupo com mais atividades, mostram-se só as primeiras. */
const MAX_GROUP_ICONS = 3;

/**
 * Ícones dos inícios dos trilhos, desenhados quando o mapa os pede: `start-mtb`
 * (a atividade), `group-12-00100100` (quantos, e um 1 por cada atividade de
 * `ACTIVITY_TYPES` que lá está) e `chosen-0` (lugar na escolha).
 * São imagens, e não texto do mapa, para não dependerem das fontes do estilo.
 */
export function addPinImages(map: MapLibreMap): void {
    map.setMissingStyleImageResolver((id) => {
        const image = drawImage(id);

        if (image && !map.hasImage(id)) {
            map.addImage(id, image, { pixelRatio: RATIO });
        }
    });
}

function drawImage(id: string): ImageData | null {
    const [kind, value, flags = ''] = id.split('-');

    switch (kind) {
        case 'start':
            return draw(PIN, PIN, (ctx) => {
                drawDisc(ctx, PIN / 2, PIN / 2, PIN / 2 - 1, '#ffffff');
                drawActivity(ctx, value, PIN / 2, PIN / 2, PIN - 6);
            });
        case 'chosen': {
            const index = Number(value);

            return draw(PIN, PIN, (ctx) => {
                drawDisc(ctx, PIN / 2, PIN / 2, PIN / 2 - 1, '#ffffff');
                drawDisc(
                    ctx,
                    PIN / 2,
                    PIN / 2,
                    PIN / 2 - 3,
                    selectionColor(index),
                );
                drawText(
                    ctx,
                    String(index + 1),
                    PIN / 2,
                    PIN / 2,
                    selectionTextColor(index),
                );
            });
        }
        case 'group':
            return drawGroup(
                value,
                ACTIVITY_TYPES.filter((_, i) => flags[i] === '1').slice(
                    0,
                    MAX_GROUP_ICONS,
                ),
            );
        default:
            return null;
    }
}

/** Uma etiqueta com as atividades do grupo e o número de trilhos. */
function drawGroup(count: string, activities: string[]): ImageData | null {
    const step = GROUP_ICON - 4;
    const iconsWidth = GROUP_ICON + (activities.length - 1) * step;
    const textWidth = count.length * 8.5;
    const width = Math.ceil(6 + iconsWidth + 4 + textWidth + 8);
    const middle = GROUP_HEIGHT / 2;

    return draw(width, GROUP_HEIGHT, (ctx) => {
        ctx.beginPath();
        ctx.roundRect(1, 1, width - 2, GROUP_HEIGHT - 2, middle - 1);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.lineWidth = 1.5;
        ctx.strokeStyle = legColors.stage;
        ctx.stroke();
        activities.forEach((activity, i) => {
            const x = 6 + GROUP_ICON / 2 + i * step;
            drawDisc(ctx, x, middle, GROUP_ICON / 2 + 1, '#ffffff');
            drawActivity(ctx, activity, x, middle, GROUP_ICON);
        });
        drawText(
            ctx,
            count,
            6 + iconsWidth + 4 + textWidth / 2,
            middle,
            legColors.stage,
        );
    });
}

function draw(
    width: number,
    height: number,
    content: (ctx: CanvasRenderingContext2D) => void,
): ImageData | null {
    const canvas = document.createElement('canvas');
    canvas.width = width * RATIO;
    canvas.height = height * RATIO;
    const ctx = canvas.getContext('2d');

    if (!ctx) {
        return null;
    }

    ctx.scale(RATIO, RATIO);
    content(ctx);

    return ctx.getImageData(0, 0, canvas.width, canvas.height);
}

function drawDisc(
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    radius: number,
    color: string,
): void {
    ctx.beginPath();
    ctx.arc(x, y, radius, 0, Math.PI * 2);
    ctx.fillStyle = color;
    ctx.fill();
}

function drawActivity(
    ctx: CanvasRenderingContext2D,
    activity: string,
    x: number,
    y: number,
    diameter: number,
): void {
    const { paths, color, ink } = activityIcon(activity);
    const size = diameter * 0.66;

    drawDisc(ctx, x, y, diameter / 2, color);
    ctx.save();
    ctx.translate(x - size / 2, y - size / 2);
    ctx.scale(size / 24, size / 24);
    ctx.lineWidth = 2.3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = ink;
    paths.forEach((path) => ctx.stroke(new Path2D(path)));
    ctx.restore();
}

function drawText(
    ctx: CanvasRenderingContext2D,
    text: string,
    x: number,
    y: number,
    color: string,
): void {
    ctx.fillStyle = color;
    ctx.font = '700 14px Inter, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, x, y + 0.5);
}
