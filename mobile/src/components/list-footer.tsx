import type { PagedState } from '@/lib/use-api';

import { Notice } from './ui';

/** Fim de uma lista com páginas: a carregar, erro ou vazia. */
export function ListFooter({ list, empty }: { list: Omit<PagedState<never>, 'setData' | 'data'> & { data: unknown[] | null }; empty: string }) {
    if (list.loadingMore || (list.loading && !list.data)) {
        return <Notice loading />;
    }
    if (list.error) {
        return <Notice text={list.error} onRetry={() => void list.reload()} />;
    }

    return list.data?.length === 0 ? <Notice text={empty} /> : <></>;
}
