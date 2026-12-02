import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useTrans } from '@/hooks/use-trans';

const LABEL: Record<string, string> = { csv: 'CSV', xlsx: 'Excel (XLSX)', pdf: 'PDF', txt: 'Text (TXT)' };

/** Export button with a format choice. Large exports come back as a bell notification (24 h link). */
export function ExportMenu({ href, formats = ['csv', 'xlsx'], label = 'Export', size = 'default', variant = 'outline', testId }: { href: string; formats?: string[]; label?: string; size?: 'default' | 'sm' | 'icon'; variant?: 'outline' | 'ghost'; testId?: string }) {
    const { t } = useTrans();
    const url = (format: string) => `${href}${href.includes('?') ? '&' : '?'}format=${format}`;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant={variant} size={size} data-test={testId}>
                    <Download className={size === 'sm' ? 'size-3.5' : undefined} />
                    {size !== 'icon' && t(label)}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">{t('Big exports arrive in the bell')}</DropdownMenuLabel>
                {formats.map((f) => (
                    <DropdownMenuItem key={f} asChild>
                        <a href={url(f)} data-test={testId ? `${testId}-${f}` : undefined}>{LABEL[f] ?? f.toUpperCase()}</a>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
