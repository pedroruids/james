import type { DayWeather } from '../types';
import { dateIn, dayLine, daysUntil, longDate, millimetres, sky, temperatures } from '../weather';

const now = new Date(2026, 11, 30, 22, 15);
const summary = {
    hour: 8, code: 61, temp_min: 8, temp_max: 14, rain_mm: 1.2, rain_chance: 60, wind: 12, gust: 30,
    sunrise: '07:58', sunset: '17:15', arrives_at: '13:00', after_dark: false, complete: true,
};
const day: DayWeather = { date: '2026-12-31', status: 'ok', summary, hours: [], wind: null, alerts: [] };

it('dá nome aos códigos do tempo', () => {
    expect([0, 2, 3, 45, 51, 61, 63, 66, 73, 80, 95].map((c) => sky(c).label)).toEqual([
        'Céu limpo', 'Algumas nuvens', 'Nublado', 'Nevoeiro', 'Chuvisco', 'Chuva fraca', 'Chuva', 'Chuva gelada', 'Neve', 'Aguaceiros', 'Trovoada',
    ]);
});

it('resume o dia numa linha', () => {
    expect(dayLine(day)).toBe('Chuva fraca, 8° a 14° · chuva 60%');
    expect(dayLine({ ...day, summary: { ...summary, code: 0, rain_chance: 10 } })).toBe('Céu limpo, 8° a 14°');
    expect(dayLine({ ...day, summary: null })).toBeNull();
    expect(temperatures({ temp_min: 9, temp_max: 9 })).toBe('9°');
    expect(millimetres(1.24)).toBe('1,2 mm');
});

it('conta os dias na hora do telemóvel, também na passagem do ano', () => {
    expect(dateIn(0, now)).toBe('2026-12-30');
    expect(dateIn(2, now)).toBe('2027-01-01');
    expect(daysUntil('2027-01-01', now)).toBe(2);
    expect(['2026-12-30', '2026-12-31', '2027-01-01'].map((d) => longDate(d, now))).toEqual([
        'Hoje, 30 de dezembro', 'Amanhã, 31 de dezembro', 'Sexta, 1 de janeiro',
    ]);
});
