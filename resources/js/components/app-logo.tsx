import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <AppLogoIcon className="size-8! shrink-0" />
            <span className="truncate font-display text-xl leading-none font-bold tracking-tight text-forest dark:text-white">
                {name}
            </span>
        </>
    );
}
