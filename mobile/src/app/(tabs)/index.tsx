import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useRef, useState } from 'react';
import { FlatList, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppHeader } from '@/components/app-header';
import { EntryCard } from '@/components/entry-card';
import { ListFooter } from '@/components/list-footer';
import { Choice } from '@/components/sheet';
import { Button, Label, Notice, OfflineBanner, Segmented, Text, Title } from '@/components/ui';
import { WeatherLine } from '@/components/weather';
import { climb, dayOf, km, plural, wholeKm } from '@/lib/format';
import { useSession } from '@/lib/session';
import { colors } from '@/lib/theme';
import type { Entry, NextRoute } from '@/lib/types';
import { usePages } from '@/lib/use-api';
import { useNextRoute } from '@/lib/use-next-route';
import { useRouteWeather } from '@/lib/use-route-weather';
import { useRecorder } from '@/recording/recorder';

export default function Home() {
    const { user } = useSession();

    return user ? <MemberHome key={user.id} /> : <Welcome />;
}

type Source = 'all' | 'shared' | 'public';

/** Com sessão: o que importa hoje e o feed. */
function MemberHome() {
    const insets = useSafeAreaInsets();
    const next = useNextRoute();
    const [source, setSource] = useState<Source>('all');
    const list = usePages<Entry>(`feed${source === 'all' ? '' : `?source=${source}`}`);
    const { refresh } = useSession();
    const { reload } = list;
    const opened = useRef(false);

    useFocusEffect(useCallback(() => {
        if (opened.current) {
            void reload();
            void refresh();
        }
        opened.current = true;
    }, [reload, refresh]));

    return (
        <FlatList
            style={{ flex: 1 }}
            contentContainerStyle={{ paddingTop: insets.top + 10, paddingHorizontal: 16, paddingBottom: 44, gap: 12 }}
            data={list.data ?? []}
            keyExtractor={(entry) => String(entry.id)}
            renderItem={({ item }) => (
                <EntryCard entry={item} onSeals={(seals) => list.setData((entries) => entries.map((e) => (e.id === item.id ? { ...e, seals } : e)))} />
            )}
            refreshing={false}
            onRefresh={() => void Promise.all([next.reload(), list.reload(), refresh()])}
            onEndReached={list.loadMore}
            onEndReachedThreshold={0.6}
            ListHeaderComponent={
                <View style={{ gap: 14 }}>
                    <AppHeader />
                    <OfflineBanner visible={list.stale || next.stale} />
                    {next.data ? <Hero next={next.data.data} /> : <Notice loading={next.loading} text={next.error} onRetry={() => void next.reload()} />}
                    <Title size={21}>Feed</Title>
                    <Segmented label="De quem" value={source} onChange={setSource} options={[
                        { value: 'all', label: 'Tudo' }, { value: 'shared', label: 'Partilhadas' }, { value: 'public', label: 'Públicas' },
                    ]} />
                </View>
            }
            ListFooterComponent={<ListFooter list={list} empty={source === 'shared'
                ? 'Quando alguém partilhar uma rota contigo, as publicações dela aparecem aqui.' : 'Ainda não há publicações aqui.'} />}
        />
    );
}

/** O cartão do dia: em viagem, antes de partir ou ainda sem rotas. */
function Hero({ next }: { next: NextRoute | null }) {
    const router = useRouter();
    const { activity } = useRecorder();

    if (activity) {
        // Uma gravação que ficou aberta quando a app fechou volta em pausa.
        const paused = activity.status === 'paused';

        return (
            <HeroCard label={paused ? 'Em pausa' : 'A gravar'} title={paused ? 'Tens uma gravação em pausa' : 'Tens uma gravação a decorrer'}
                text={`${km(activity.distance)} · ${activity.name}${paused ? '. Continua ou termina para a guardar.' : ''}`}>
                <Button title="Voltar à gravação" kind="go" onPress={() => router.push('/copiloto')} />
            </HeroCard>
        );
    }
    if (next === null) {
        return (
            <HeroCard label="Começa por aqui" title="Ainda não tens nenhuma rota para fazer" text="Escolhe um Caminho ou um trilho, ou grava a tua próxima saída.">
                <Button title="Ver os Caminhos" kind="go" onPress={() => router.navigate('/caminhos')} />
                <Button title="Explorar trilhos" kind="outline" onPress={() => router.navigate('/explorar')} />
            </HeroCard>
        );
    }

    const { itinerary, leg, day } = next;
    const open = () => router.push({ pathname: '/rota/[slug]', params: { slug: itinerary.slug } });
    const days = itinerary.stages_count;

    if (next.phase === 'ongoing') {
        return (
            <HeroCard label={`${next.done_today ? 'Amanhã' : 'Hoje'}, dia ${day} de ${days}`} title={leg.name}
                text={[km(leg.distance_m), climb(leg.elevation_gain_m), next.sleep ? `dormes em ${next.sleep}` : null].filter(Boolean).join(' · ')}>
                <HeroWeather next={next} />
                <Button title={next.done_today ? `Ver o dia ${day}` : `Começar o dia ${day}`} kind="go"
                    onPress={() => (next.done_today ? open() : router.push({ pathname: '/preparar', params: { rota: itinerary.slug, dia: String(leg.id) } }))} />
                <Button title="Abrir a rota" kind="outline" onPress={open} />
            </HeroCard>
        );
    }

    return (
        <HeroCard label="A tua próxima rota" title={itinerary.name} text={[
            [itinerary.starts_on ? dayOf(new Date(`${itinerary.starts_on}T00:00:00`)) : null, plural(days, 'dia', 'dias'), wholeKm(itinerary.distance_m)].filter(Boolean).join(' · '),
            next.nights_missing > 0 ? `Falta escolher onde dormir em ${plural(next.nights_missing, 'dia', 'dias')}.` : null,
        ].filter(Boolean).join('. ')}>
            <HeroWeather next={next} />
            {next.nights_missing > 0 && (
                <Button title="Escolher onde dormir" kind="go"
                    onPress={() => router.push({ pathname: '/rota/[slug]', params: { slug: itinerary.slug, tab: 'plan' } })} />
            )}
            <Button title="Abrir a rota" kind={next.nights_missing > 0 ? 'outline' : 'go'} onPress={open} />
        </HeroCard>
    );
}

/** O tempo no dia que o cartão mostra; sem data de partida ou sem previsão, nada. */
function HeroWeather({ next }: { next: NextRoute }) {
    const { data } = useRouteWeather(next.itinerary.slug);

    return <WeatherLine weather={data?.days.find((d) => d.leg_id === next.leg.id)} color="#FFFFFF" alertColor={colors.caminho} />;
}

function HeroCard({ label, title, text, children }: { label: string; title: string; text?: string; children: React.ReactNode }) {
    return (
        <View style={{ backgroundColor: colors.forest, borderRadius: 22, padding: 16, gap: 6 }}>
            <Label color={colors.caminho}>{label}</Label>
            <Title size={25} color="#FFFFFF">{title}</Title>
            {text ? <Text size={14} color="#FFFFFF" style={{ lineHeight: 20 }}>{text}</Text> : null}
            <View style={{ gap: 8, marginTop: 8 }}>{children}</View>
        </View>
    );
}

/** Sem sessão: o que se pode fazer, sem pedir conta. */
function Welcome() {
    const insets = useSafeAreaInsets();
    const router = useRouter();

    return (
        <ScrollView contentContainerStyle={{ paddingTop: insets.top + 10, paddingHorizontal: 16, paddingBottom: 32, gap: 14 }}>
            <AppHeader />
            <View style={{ backgroundColor: colors.forest, borderRadius: 22, padding: 18, gap: 10 }}>
                <Title size={29} color="#FFFFFF">Escolhe um trilho, segue-o e guarda o que fizeste</Title>
                <Text color="#FFFFFF" style={{ lineHeight: 22 }}>
                    Podes ver tudo e seguir um trilho sem conta. Só pedimos conta para guardar e partilhar.
                </Text>
                <Button title="Ver o que há perto de mim" kind="go" icon="target" style={{ marginTop: 6 }} onPress={() => router.push('/perto')} />
            </View>
            <Title size={21}>O que queres fazer?</Title>
            <Choice icon="arrow" title="Fazer um Caminho de Santiago" detail="Com etapas, sítios e avisos" onPress={() => router.navigate('/caminhos')} />
            <Choice icon="record" title="Gravar uma saída agora" detail="A pé ou de bicicleta" onPress={() => router.push({ pathname: '/preparar', params: { livre: '1' } })} />
            <Choice icon="file" title="Juntar um GPX que já fiz" detail="Do Garmin, Karoo, Strava ou outro" onPress={() => router.push('/juntar')} />
            <Text size={13} color={colors.muted} style={{ lineHeight: 19 }}>
                A localização só é pedida quando carregas em Começar ou em "Ver o que há perto de mim".
            </Text>
        </ScrollView>
    );
}
