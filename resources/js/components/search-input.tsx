import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

/** Debounced search box that reloads the current page with ?search=. */
export function SearchInput({ value, placeholder }: { value: string; placeholder?: string }) {
    const { t } = useTrans();
    const [q, setQ] = useState(value);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const id = setTimeout(() => {
            router.get(window.location.pathname, q ? { search: q } : {}, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);

        return () => clearTimeout(id);
    }, [q]);

    return (
        <div className="relative w-full sm:w-72">
            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
            <Input
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder={placeholder ?? t('Search...')}
                className="pl-8"
                type="search"
            />
        </div>
    );
}
