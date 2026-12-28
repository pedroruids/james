import { Form, router } from '@inertiajs/react';
import {
    Check,
    Copy,
    Globe,
    Link2,
    Lock,
    RefreshCw,
    Trash2,
    UserPlus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import ItineraryController from '@/actions/App/Http/Controllers/ItineraryController';
import ItinerarySharingController from '@/actions/App/Http/Controllers/ItinerarySharingController';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/itinerary-settings-fields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Itinerary, ItinerarySharing, MemberRole } from '@/types';

const roleLabels: Record<MemberRole, string> = {
    companion: 'Faz a rota comigo',
    viewer: 'Acompanha no feed',
    editor: 'Acompanha e escreve no feed',
};

const inviteLinks: Record<MemberRole, string> = {
    companion: 'Link para fazer a rota',
    viewer: 'Link para acompanhar',
    editor: 'Link para acompanhar e escrever',
};

const roles = Object.keys(roleLabels) as MemberRole[];

const visibilities: {
    value: Itinerary['visibility'];
    label: string;
    text: string;
    icon: LucideIcon;
}[] = [
    {
        value: 'private',
        label: 'Só eu e os convidados',
        text: 'Não aparece a mais ninguém',
        icon: Lock,
    },
    {
        value: 'unlisted',
        label: 'Quem tiver o link',
        text: 'Não aparece no Explorar',
        icon: Link2,
    },
    {
        value: 'public',
        label: 'Toda a gente',
        text: 'Aparece no Explorar. Onde dormes continua a ser só para os convidados',
        icon: Globe,
    },
];

type Props = {
    itinerary: Itinerary;
    sharing: ItinerarySharing;
};

/**
 * Partilha da rota, para o dono: link (rotas por link), convidados com
 * que fazem a rota ou só a acompanham, e links de convite.
 */
export function ItinerarySharingPanel({ itinerary, sharing }: Props) {
    const slug = itinerary.slug;
    const options = { preserveScroll: true };

    return (
        <section
            aria-label="Partilhar"
            className="flex flex-col gap-4 rounded-2xl bg-card p-4"
        >
            <VisibilityChoice itinerary={itinerary} />

            {sharing.share_url && (
                <div className="flex flex-col gap-1.5">
                    <span className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                        Link da rota
                    </span>
                    <CopyField value={sharing.share_url} />
                    <button
                        type="button"
                        onClick={() => {
                            if (
                                confirm(
                                    'Gerar um link novo? O link atual deixa de funcionar.',
                                )
                            ) {
                                router.post(
                                    ItinerarySharingController.regenerateLink.url(
                                        slug,
                                    ),
                                    {},
                                    options,
                                );
                            }
                        }}
                        className="flex items-center gap-1 self-start text-xs text-muted-foreground underline"
                    >
                        <RefreshCw className="size-3" /> Gerar link novo
                    </button>
                </div>
            )}

            <div className="flex flex-col gap-2">
                <span className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                    Convidados
                </span>
                <p className="text-xs text-muted-foreground">
                    Quem faz a rota contigo confirma quando começou e escreve no
                    feed. Quem acompanha recebe as novidades.
                </p>
                {sharing.members.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Ainda não convidaste ninguém.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-2">
                        {sharing.members.map((member) => (
                            <li
                                key={member.id}
                                className="flex flex-col gap-1 rounded-lg bg-background p-2"
                            >
                                <div className="flex items-center gap-2">
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-semibold">
                                            {member.user.name}
                                        </span>
                                        <span className="block truncate text-xs text-muted-foreground">
                                            {member.user.email}
                                        </span>
                                    </span>
                                    <button
                                        type="button"
                                        aria-label={`Tirar ${member.user.name}`}
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    `Tirar ${member.user.name} da rota?`,
                                                )
                                            ) {
                                                router.delete(
                                                    ItinerarySharingController.destroyMember.url(
                                                        [slug, member.id],
                                                    ),
                                                    options,
                                                );
                                            }
                                        }}
                                        className="text-muted-foreground hover:text-destructive"
                                    >
                                        <Trash2 className="size-4" />
                                    </button>
                                </div>
                                <select
                                    aria-label={`O que ${member.user.name} faz na rota`}
                                    value={member.role}
                                    onChange={(e) =>
                                        router.patch(
                                            ItinerarySharingController.updateMember.url(
                                                [slug, member.id],
                                            ),
                                            { role: e.target.value },
                                            options,
                                        )
                                    }
                                    className={selectClass}
                                >
                                    <RoleOptions />
                                </select>
                            </li>
                        ))}
                    </ul>
                )}

                <Form
                    {...ItinerarySharingController.storeMember.form(slug)}
                    options={options}
                    resetOnSuccess={['email']}
                    className="flex flex-col gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Input
                                name="email"
                                type="email"
                                required
                                placeholder="Email de quem já tem conta"
                                aria-label="Email do convidado"
                            />
                            <InputError message={errors.email} />
                            <div className="flex gap-2">
                                <select
                                    name="role"
                                    defaultValue="companion"
                                    aria-label="O que faz na rota"
                                    className={selectClass}
                                >
                                    <RoleOptions />
                                </select>
                                <Button
                                    size="sm"
                                    disabled={processing}
                                    className="h-9"
                                >
                                    <UserPlus /> Convidar
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <div className="flex flex-col gap-2">
                <span className="text-xs font-bold tracking-wide text-muted-foreground uppercase">
                    Links de convite
                </span>
                <p className="text-xs text-muted-foreground">
                    Para quem ainda não tem conta: quem abrir o link entra (ou
                    cria conta) e fica convidado.
                </p>
                {sharing.invites.map((invite) => (
                    <div
                        key={invite.id}
                        className="flex flex-col gap-1 rounded-lg bg-background p-2"
                    >
                        <div className="flex items-center gap-2 text-xs">
                            <span className="font-semibold">
                                {roleLabels[invite.role]}
                            </span>
                            <span className="text-muted-foreground">
                                ·{' '}
                                {invite.uses === 1
                                    ? '1 pessoa entrou'
                                    : `${invite.uses} pessoas entraram`}
                            </span>
                            <button
                                type="button"
                                aria-label="Apagar link de convite"
                                onClick={() =>
                                    router.delete(
                                        ItinerarySharingController.destroyInvite.url(
                                            [slug, invite.id],
                                        ),
                                        options,
                                    )
                                }
                                className="ml-auto text-muted-foreground hover:text-destructive"
                            >
                                <Trash2 className="size-4" />
                            </button>
                        </div>
                        <CopyField value={invite.url} />
                    </div>
                ))}
                <div className="flex flex-wrap gap-2">
                    {roles.map((role) => (
                        <Button
                            key={role}
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    ItinerarySharingController.storeInvite.url(
                                        slug,
                                    ),
                                    { role },
                                    options,
                                )
                            }
                        >
                            <Link2 /> {inviteLinks[role]}
                        </Button>
                    ))}
                </div>
            </div>
        </section>
    );
}

function RoleOptions() {
    return (
        <>
            {roles.map((role) => (
                <option key={role} value={role}>
                    {roleLabels[role]}
                </option>
            ))}
        </>
    );
}

function CopyField({ value }: { value: string }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        await navigator.clipboard.writeText(value);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <div className="flex gap-1.5">
            <Input
                readOnly
                value={value}
                onFocus={(e) => e.target.select()}
                aria-label="Link"
                className="h-8 text-xs"
            />
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={copy}
                aria-label="Copiar link"
                className="h-8"
            >
                {copied ? <Check /> : <Copy />}
            </Button>
        </div>
    );
}

/** Quem pode ver a rota, guardado mal se escolhe. */
function VisibilityChoice({ itinerary }: { itinerary: Itinerary }) {
    const [saving, setSaving] = useState<Itinerary['visibility'] | null>(null);
    const current = saving ?? itinerary.visibility;

    return (
        <fieldset className="flex flex-col">
            <legend className="mb-1 font-display text-xl leading-tight font-bold">
                Quem pode ver
            </legend>
            {visibilities.map(({ value, label, text, icon: Icon }) => (
                <label
                    key={value}
                    className="flex min-h-14 cursor-pointer items-center gap-3 border-b py-2 last:border-b-0"
                >
                    <input
                        type="radio"
                        name="quem-ve"
                        checked={current === value}
                        disabled={saving !== null}
                        onChange={() =>
                            router.patch(
                                ItineraryController.update.url(itinerary.slug),
                                {
                                    name: itinerary.name,
                                    description: itinerary.description,
                                    activity_type: itinerary.activity_type,
                                    visibility: value,
                                },
                                {
                                    preserveScroll: true,
                                    preserveState: true,
                                    onStart: () => setSaving(value),
                                    onFinish: () => setSaving(null),
                                },
                            )
                        }
                        className="size-5 shrink-0 accent-forest"
                    />
                    <Icon className="size-4 shrink-0 text-muted-foreground" />
                    <span>
                        <span className="block font-semibold">{label}</span>
                        <span className="block text-sm text-muted-foreground">
                            {text}
                        </span>
                    </span>
                </label>
            ))}
            <p className="mt-1 text-sm text-muted-foreground">
                {itinerary.feed_visibility === 'members'
                    ? 'O feed é só para ti e os convidados.'
                    : 'Quem vê a rota também vê o feed.'}
            </p>
        </fieldset>
    );
}
