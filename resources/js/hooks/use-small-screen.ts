import { useEffect, useState } from 'react';

/** Ecrã em que as páginas com mapa ficam numa coluna só (abaixo de `lg`). */
export function useSmallScreen(): boolean {
    const [small, setSmall] = useState(false);

    useEffect(() => {
        const query = window.matchMedia('(max-width: 1023px)');
        const update = () => setSmall(query.matches);
        update();
        query.addEventListener('change', update);

        return () => query.removeEventListener('change', update);
    }, []);

    return small;
}
