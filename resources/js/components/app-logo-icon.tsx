import type { SVGAttributes } from 'react';
import { cn } from '@/lib/utils';

type Props = SVGAttributes<SVGElement> & {
    /** Cor do cume: laranja em fundo claro e amarelo em fundo escuro. */
    summitClassName?: string;
};

/**
 * O símbolo do james: um cume visto num mapa, em curvas de nível.
 * As linhas usam a cor do texto. O favicon (`public/favicon.svg`) tem
 * só uma linha, para se ler a 16 px.
 */
export default function AppLogoIcon({
    className,
    summitClassName = 'fill-variant dark:fill-caminho',
    ...props
}: Props) {
    return (
        <svg
            viewBox="3 4 96 92"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            {...props}
            className={cn('text-forest dark:text-white', className)}
        >
            <path
                stroke="currentColor"
                strokeWidth={7}
                d="M94.3 51.0C95.2 58.1 92.8 67.9 88.7 73.9C84.6 79.9 76.3 84.1 69.7 86.9C63.1 89.6 55.9 90.4 49.0 90.4C42.1 90.3 34.5 89.6 28.5 86.5C22.4 83.5 16.3 77.9 12.7 71.9C9.2 66.0 7.5 58.1 7.2 51.0C6.9 43.9 8.0 35.7 11.2 29.2C14.4 22.7 20.2 15.4 26.5 12.1C32.8 8.8 42.1 8.4 49.0 9.5C55.9 10.5 62.0 14.9 67.8 18.5C73.5 22.1 79.0 25.7 83.4 31.1C87.8 36.5 93.4 43.9 94.3 51.0ZM80.2 49.3C80.8 54.0 79.2 60.5 76.5 64.4C73.8 68.4 68.4 71.2 64.0 73.0C59.7 74.8 54.9 75.3 50.4 75.3C45.8 75.3 40.8 74.8 36.8 72.7C32.8 70.7 28.8 67.0 26.4 63.1C24.1 59.2 22.9 54.0 22.8 49.3C22.6 44.6 23.3 39.2 25.4 34.9C27.5 30.6 31.4 25.8 35.5 23.6C39.7 21.5 45.8 21.2 50.4 21.9C54.9 22.6 59.0 25.5 62.7 27.8C66.5 30.2 70.2 32.6 73.1 36.2C76.0 39.8 79.7 44.6 80.2 49.3Z"
            />
            <path
                className={summitClassName}
                d="M67.9 47.8C68.2 50.4 67.3 53.9 65.8 56.0C64.4 58.2 61.4 59.7 59.0 60.7C56.6 61.7 54.0 62.0 51.6 62.0C49.1 62.0 46.4 61.7 44.2 60.6C42.0 59.5 39.8 57.5 38.5 55.3C37.2 53.2 36.6 50.4 36.5 47.8C36.4 45.2 36.8 42.3 38.0 39.9C39.1 37.6 41.2 35.0 43.5 33.8C45.7 32.6 49.1 32.5 51.6 32.8C54.0 33.2 56.3 34.8 58.3 36.1C60.4 37.4 62.4 38.7 64.0 40.6C65.5 42.6 67.5 45.2 67.9 47.8Z"
            />
        </svg>
    );
}
