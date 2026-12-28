import { usePage } from '@inertiajs/react';
import { sectionOf } from '@/lib/navigation';
import type { Section } from '@/lib/navigation';

/** A entrada do menu da página aberta. */
export function useSection(): Section | null {
    const { url, props } = usePage();

    return sectionOf(url, props);
}
