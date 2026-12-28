import { Search, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Props = {
    label: string;
    placeholder: string;
    value: string | null;
    onSearch: (text: string) => void;
    /** Com um botão amarelo a dizer o que faz, para a primeira página. */
    prominent?: boolean;
    className?: string;
};

export function SearchBox({
    label,
    placeholder,
    value,
    onSearch,
    prominent = false,
    className,
}: Props) {
    const [text, setText] = useState(value ?? '');

    return (
        <form
            role="search"
            onSubmit={(e) => {
                e.preventDefault();
                onSearch(text.trim());
            }}
            className={cn(
                'flex items-center gap-2 rounded-xl border bg-card pl-3 text-foreground focus-within:border-forest focus-within:ring-2 focus-within:ring-forest/25',
                prominent ? 'p-2 pl-4' : 'h-11',
                className,
            )}
        >
            <Search className="size-5 shrink-0 text-muted-foreground" />
            <input
                aria-label={label}
                placeholder={placeholder}
                value={text}
                onChange={(e) => setText(e.target.value)}
                className="h-10 min-w-0 flex-1 bg-transparent text-base outline-none placeholder:text-muted-foreground"
            />
            {text !== '' && !prominent && (
                <button
                    type="button"
                    aria-label="Limpar a pesquisa"
                    onClick={() => {
                        setText('');

                        if (value) {
                            onSearch('');
                        }
                    }}
                    className="flex size-10 items-center justify-center text-muted-foreground"
                >
                    <X className="size-4" />
                </button>
            )}
            {prominent && (
                <Button className="h-11 bg-caminho px-5 text-[#17211b] hover:bg-caminho/85">
                    Procurar
                </Button>
            )}
        </form>
    );
}
