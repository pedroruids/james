import { dateOfDay, departure, progress } from '../route-day';
import type { ItineraryDetail } from '../types';

const now = new Date(2027, 4, 4, 9);

function route({ startsOn = null, started = null, done = [] }: { startsOn?: string | null; started?: string | null; done?: number[] }) {
    return {
        data: { starts_on: startsOn, legs: [1, 2, 3].map((day) => ({ id: day * 10, kind: 'stage', day })) },
        meta: {
            crew: [{ user: { id: 1, name: 'Ana' }, owner: true, entry_id: null, started_at: started }],
            done: done.map((day) => ({ leg_id: day * 10, done: true, distance_m: 20000 })),
        },
    } as unknown as ItineraryDetail;
}

describe('progress', () => {
    it('antes de partir aponta para o primeiro dia', () => {
        expect(progress(route({ startsOn: '2027-05-10' }), 1, now)).toMatchObject({ started: false, day: 1 });
        expect(progress(route({}), 1, now)).toMatchObject({ started: false, day: 1 });
    });

    it('sem nada feito segue o calendário', () => {
        expect(progress(route({ startsOn: '2027-05-03' }), 1, now)).toMatchObject({ started: true, day: 2 });
    });

    it('com dias feitos vai para o seguinte, mesmo com atraso', () => {
        expect(progress(route({ startsOn: '2027-05-01', done: [1] }), 1, now)).toMatchObject({ started: true, day: 2, doneMeters: 20000 });
        expect(progress(route({ done: [1, 2, 3] }), 1, now)).toMatchObject({ finished: true, day: 3 });
    });
});

it('a partida real vale mais do que a prevista', () => {
    const from = departure(route({ startsOn: '2027-05-01', started: new Date(2027, 4, 3, 8, 5).toISOString() }), 1);
    expect(from).toEqual(new Date(2027, 4, 3));
    expect(dateOfDay(from, 2)).toEqual(new Date(2027, 4, 4));
});
