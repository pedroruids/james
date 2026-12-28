import { Redirect, useRouter, type Href } from 'expo-router';

import { Choice, SheetBody } from '@/components/sheet';
import { useFollow } from '@/lib/follow';
import { km } from '@/lib/format';
import { useNextRoute } from '@/lib/use-next-route';
import { useRecorder } from '@/recording/recorder';

/** O botão do meio: tudo o que se pode começar, num só sítio. */
export default function Begin() {
    const router = useRouter();
    const next = useNextRoute().data?.data ?? null;
    const follow = useFollow();

    if (useRecorder().activity) {
        return <Redirect href="/copiloto" />;
    }

    const go = (href: Href) => () => router.replace(href);
    // Um trilho escolhido antes e ainda por fazer, que não seja o dia da rota.
    const chosen = follow && follow.legId !== next?.leg.id ? follow : null;

    return (
        <SheetBody title="O que vais fazer?" onClose={() => (router.canGoBack() ? router.back() : router.replace('/'))}>
            {next && (
                <Choice main icon="arrow" title={`Começar o dia ${next.day}`} detail={`${next.leg.name}, ${km(next.leg.distance_m)}\n${next.itinerary.name}`}
                    onPress={go({ pathname: '/preparar', params: { rota: next.itinerary.slug, dia: String(next.leg.id) } })} />
            )}
            {chosen && (
                <Choice main={!next} icon="flag" title={`Seguir ${chosen.name}`} detail={[km(chosen.distance), chosen.context].filter(Boolean).join(' · ')}
                    onPress={go('/preparar')} />
            )}
            <Choice main={!next && !chosen} icon="record" title="Gravar sem seguir nada" detail="Sais e a app regista por onde andaste"
                onPress={go({ pathname: '/preparar', params: { livre: '1' } })} />
            <Choice icon="search" title="Seguir outro trilho ou rota" detail="Escolhes nos teus ou em Explorar" onPress={() => {
                router.dismissTo('/explorar');
            }} />
            <Choice icon="file" title="Já fiz, tenho o GPX" detail="Juntas o ficheiro ao dia certo" onPress={go('/juntar')} />
        </SheetBody>
    );
}
