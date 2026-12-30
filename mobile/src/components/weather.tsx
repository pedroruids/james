import * as Linking from 'expo-linking';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';

import { km } from '@/lib/format';
import { colors } from '@/lib/theme';
import type { DayWeather, WeatherAlert, WindSide } from '@/lib/types';
import { useApi } from '@/lib/use-api';
import { alertIcons, alertLevels, alertSources, dateIn, dayLine, daysUntil, longDate, millimetres, sky, temperatures, windSides } from '@/lib/weather';

import { Icon, type IconName } from './icon';
import { Card, Notice, Text, Touch } from './ui';

/** A partir daqui (dias) a previsão muda muito. */
const UNSURE_DAYS = 7;
const FORECAST_DAYS = 16;
const FIRST_HOUR = 5;
const LAST_HOUR = 20;

/** O tempo de um dia numa linha, para listas e cartões. */
export function WeatherLine({ weather, color = colors.muted, alertColor = colors.variant }: {
    weather: DayWeather | undefined; color?: string; alertColor?: string;
}) {
    const line = weather && dayLine(weather);
    if (!weather || (!line && weather.alerts.length === 0)) {
        return null;
    }

    return (
        <View style={{ gap: 2, marginTop: 2 }}>
            {line && weather.summary && (
                <View style={styles.line}>
                    <Icon name={sky(weather.summary.code).icon} size={17} color={color} />
                    <Text size={13} color={color} style={{ flexShrink: 1 }}>{line}</Text>
                </View>
            )}
            {weather.alerts.length > 0 && (
                <View style={styles.line}>
                    <Icon name="warning" size={17} color={alertColor} />
                    <Text size={13} weight="bold" color={alertColor} style={{ flexShrink: 1 }}>{weather.alerts.map((a) => a.title).join(', ')}</Text>
                </View>
            )}
        </View>
    );
}

/** O tempo num dia de caminho: avisos e resumo à vista; hora a hora e vento ao tocar. */
export function DayWeatherView({ weather, stale = false }: { weather: DayWeather | undefined; stale?: boolean }) {
    const [open, setOpen] = useState(false);
    if (!weather || weather.status === 'past') {
        return null;
    }
    if (weather.status === 'later') {
        return <Note>A previsão para este dia aparece a partir de {longDate(weather.available_from!).toLowerCase()}.</Note>;
    }

    const { summary } = weather;

    return (
        <View style={{ gap: 10 }}>
            {weather.alerts.map((alert) => <Alert key={alert.kind} alert={alert} />)}
            {summary === null ? <Note>Não consegui saber a previsão. Tenta daqui a uns minutos.</Note> : (
                <>
                    <Touch onPress={() => setOpen(!open)} accessibilityState={{ expanded: open }} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 48 }}>
                        <Icon name={sky(summary.code).icon} size={32} color={colors.forest} />
                        <View style={{ flex: 1, gap: 1 }}>
                            <Text weight="bold">{sky(summary.code).label}, {temperatures(summary)}</Text>
                            <Text size={13} color={colors.muted} style={{ lineHeight: 18 }}>
                                {summary.rain_chance > 0 ? `Chuva ${summary.rain_chance}%${summary.rain_mm > 0 ? `, ${millimetres(summary.rain_mm)}` : ''}` : 'Sem chuva'}
                                {` · Vento até ${summary.wind} km/h, rajadas de ${summary.gust}`}
                            </Text>
                        </View>
                        <View style={{ transform: [{ rotate: open ? '-90deg' : '90deg' }] }}><Icon name="chevron" size={18} color={colors.muted} /></View>
                    </Touch>
                    {summary.after_dark && (
                        <Text size={14} weight="semibold" style={{ lineHeight: 20 }}>
                            {summary.complete ? `Saindo às ${summary.hour}h chegas às ${summary.arrives_at}, já de noite.` : 'Não dá para fazer num dia: aqui estão as primeiras horas.'}
                        </Text>
                    )}
                    {weather.wind && <RideWind wind={weather.wind} hour={summary.hour} />}
                    {open && <Hours weather={weather} summary={summary} />}
                    <Text size={12} color={colors.muted} style={{ lineHeight: 17 }}>
                        {stale ? 'Sem rede: esta é a última previsão guardada. ' : ''}
                        {daysUntil(weather.date) >= UNSURE_DAYS ? 'Ainda falta uma semana ou mais: isto pode mudar bastante. ' : ''}
                        Previsão: <Source label="Open-Meteo.com" url="https://open-meteo.com/" /> (CC BY 4.0).
                    </Text>
                </>
            )}
        </View>
    );
}

function Hours({ weather, summary }: { weather: DayWeather; summary: NonNullable<DayWeather['summary']> }) {
    return (
        <View>
            {summary.sunrise && summary.sunset && <Text size={14}>O sol nasce às {summary.sunrise} e põe-se às {summary.sunset}.</Text>}
            <Text size={13} color={colors.muted} style={{ lineHeight: 18, marginTop: 6, marginBottom: 4 }}>
                Onde vais a cada hora, saindo às {summary.hour}h e sem paragens:
            </Text>
            <View style={styles.row}>
                {['Hora', 'Km', 'Tempo', 'Chuva', 'Vento'].map((name, i) => <Text key={name} size={12} color={colors.muted} style={{ flex: WIDTHS[i] }}>{name}</Text>)}
            </View>
            {weather.hours.map((hour) => {
                const { label, icon } = sky(hour.code);
                const rain = hour.rain_mm > 0 ? millimetres(hour.rain_mm) : hour.rain_chance ? `${hour.rain_chance}%` : 'Não';

                return (
                    <View key={hour.time} accessible accessibilityLabel={`${hour.time}, quilómetro ${Math.round(hour.at_m / 1000)}: ${label}, ${hour.temp} graus, chuva: ${rain}, vento ${hour.wind} km/h`}
                        style={[styles.row, { minHeight: 34 }]}>
                        <Text size={14} weight="semibold" style={{ flex: WIDTHS[0] }}>{hour.time}</Text>
                        <Text size={14} style={{ flex: WIDTHS[1] }}>{Math.round(hour.at_m / 1000)}</Text>
                        <View style={[styles.line, { flex: WIDTHS[2] }]}><Icon name={icon} size={18} color={colors.forest} /><Text size={14}>{hour.temp}°</Text></View>
                        <Text size={14} style={{ flex: WIDTHS[3] }}>{rain}</Text>
                        <View style={[styles.line, { flex: WIDTHS[4], gap: 4 }]}>
                            <View style={{ transform: [{ rotate: `${hour.wind_from + 180}deg` }] }}><Icon name="straight" size={14} color={colors.muted} /></View>
                            <Text size={14}>{hour.wind} km/h</Text>
                        </View>
                    </View>
                );
            })}
        </View>
    );
}

const WIDTHS = [1, 0.7, 1.1, 1.2, 1.4];
const SIDES: WindSide[] = ['head', 'tail', 'side', 'calm'];

/** O vento ao longo do trilho, para quem vai de bicicleta. */
function RideWind({ wind, hour }: { wind: NonNullable<DayWeather['wind']>; hour: number }) {
    const meters: Record<WindSide, number> = { head: wind.head_m, tail: wind.tail_m, side: wind.side_m, calm: wind.calm_m };
    const found = SIDES.filter((side) => meters[side] > 0);
    if (found.every((side) => side === 'calm')) {
        return found.length > 0 && <Text size={14}><Text size={14} weight="bold">Vento na bicicleta:</Text> quase nenhum.</Text>;
    }

    return (
        <View style={{ gap: 6 }}>
            <Text size={14} weight="bold">Vento na bicicleta</Text>
            {(wind.better_hour !== null || wind.better_reversed) && (
                <Text size={14} style={{ lineHeight: 20 }}>
                    {[
                        wind.better_hour !== null && `Se saíres às ${wind.better_hour}h em vez das ${hour}h, apanhas menos vento contra.`,
                        wind.better_reversed && 'Ao contrário, este trilho tem menos vento contra.',
                    ].filter(Boolean).join(' ')}
                </Text>
            )}
            <View accessible accessibilityRole="image" accessibilityLabel={found.map((side) => `${windSides[side].label}: ${km(meters[side])}`).join(', ')}
                style={{ flexDirection: 'row', gap: 2, height: 14 }}>
                {wind.pieces.map((piece) => (
                    <View key={piece.from_m} style={{ flexGrow: piece.to_m - piece.from_m, flexBasis: 0, borderRadius: 2, backgroundColor: windSides[piece.side].color }} />
                ))}
            </View>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', columnGap: 14, rowGap: 4 }}>
                {found.map((side) => (
                    <View key={side} style={styles.line}>
                        <View style={{ width: 11, height: 11, borderRadius: 2, backgroundColor: windSides[side].color }} />
                        <Text size={13}>{windSides[side].label} {km(meters[side])}</Text>
                    </View>
                ))}
            </View>
        </View>
    );
}

function Alert({ alert }: { alert: WeatherAlert }) {
    const level = alertLevels[alert.level];
    const source = alertSources[alert.source];

    return (
        <View style={{ flexDirection: 'row', gap: 10, padding: 12, borderRadius: 14, borderWidth: 1.5, borderColor: level.border, backgroundColor: level.background }}>
            <Icon name={alertIcons[alert.kind]} />
            <View style={{ flex: 1, gap: 3 }}>
                <Text size={14} weight="bold">{alert.title}, {alert.when}</Text>
                <Text size={14} style={{ lineHeight: 20 }}>{alert.advice}</Text>
                {alert.text && <Text size={13} color={colors.muted} style={{ lineHeight: 18 }}>{alert.text}</Text>}
                <Text size={12} color={colors.muted} style={{ lineHeight: 17 }}>
                    {alert.source === 'james' ? '' : `${level.label} · `}{alert.area ? `${alert.area} · ` : ''}Fonte: <Source {...source} />
                </Text>
            </View>
        </View>
    );
}

function Source({ label, url }: { label: string; url: string | null }) {
    return url === null ? label : (
        <Text accessibilityRole="link" size={12} color={colors.muted} style={{ textDecorationLine: 'underline' }} onPress={() => void Linking.openURL(url)}>{label}</Text>
    );
}

/** O tempo num trilho solto: escolhe-se o dia e a hora de saída. */
export function TrackWeather({ trackId }: { trackId: number }) {
    // Depois do meio-dia, o mais certo é ser para amanhã.
    const [day, setDay] = useState(() => (new Date().getHours() >= 12 ? 1 : 0));
    const [hour, setHour] = useState(8);
    const { data, error, loading, stale, reload } = useApi<DayWeather>(`tracks/${trackId}/weather?dia=${dateIn(day)}&hora=${hour}`);

    return (
        <Card style={{ padding: 14, gap: 10 }}>
            <Text size={14} weight="bold">O tempo no trilho</Text>
            <View style={{ gap: 6 }}>
                <Stepper label="Dia" text={longDate(dateIn(day))} value={day} min={0} max={FORECAST_DAYS - 1} onChange={setDay} />
                <Stepper label="Hora de saída" text={`Saída às ${hour}h`} value={hour} min={FIRST_HOUR} max={LAST_HOUR} onChange={setHour} />
            </View>
            {data ? <DayWeatherView weather={data} stale={stale} /> : <Notice loading={loading} text={error} onRetry={() => void reload()} />}
        </Card>
    );
}

function Stepper({ label, text, value, min, max, onChange }: {
    label: string; text: string; value: number; min: number; max: number; onChange: (value: number) => void;
}) {
    const step = (icon: IconName, name: string, to: number) => (
        <Touch accessibilityLabel={`${label}: ${name}`} disabled={to < min || to > max} onPress={() => onChange(to)}
            style={{ width: 44, height: 44, alignItems: 'center', justifyContent: 'center' }}>
            <Icon name={icon} size={18} color={colors.forest} />
        </Touch>
    );

    return (
        <View style={{ flexDirection: 'row', alignItems: 'center', borderRadius: 14, backgroundColor: colors.chip }}>
            {step('back', 'antes', value - 1)}
            <Text size={14} weight="semibold" accessibilityLiveRegion="polite" style={{ flex: 1, textAlign: 'center' }}>{text}</Text>
            {step('chevron', 'depois', value + 1)}
        </View>
    );
}

function Note({ children }: { children: React.ReactNode }) {
    return <Text size={13} color={colors.muted} style={{ lineHeight: 19 }}>{children}</Text>;
}

const styles = StyleSheet.create({
    line: { flexDirection: 'row', alignItems: 'center', gap: 6 },
    row: { flexDirection: 'row', alignItems: 'center', borderBottomWidth: 1, borderBottomColor: colors.line, paddingVertical: 4 },
});
