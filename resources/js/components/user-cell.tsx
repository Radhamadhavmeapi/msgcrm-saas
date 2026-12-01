import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';

export function UserCell({ name, email, extra }: { name?: string | null; email?: string | null; extra?: React.ReactNode }) {
    const initials = useInitials();

    return (
        <div className="flex min-w-0 items-center gap-3">
            <Avatar className="size-8">
                <AvatarFallback className="bg-[color-mix(in_oklab,var(--primary)_14%,transparent)] text-xs font-semibold text-brand">{initials(name ?? email ?? '?')}</AvatarFallback>
            </Avatar>
            <div className="grid min-w-0">
                <span className="flex items-center gap-1.5 truncate font-medium">
                    {name}
                    {extra}
                </span>
                <span className="truncate text-xs text-muted-foreground">{email}</span>
            </div>
        </div>
    );
}
