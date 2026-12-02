import { Checkbox } from '@/components/ui/checkbox';
import { useTrans } from '@/hooks/use-trans';

export type Level = 'view' | 'manage' | null;

/**
 * Module x column grid with "View" and "Manage" checkboxes per cell (manage implies view).
 * Used for workspace roles (columns = roles) and platform sub-admin roles (one column).
 */
export function PermissionMatrix({
    modules,
    columns,
    value,
    onChange,
    readOnly = [],
}: {
    modules: { key: string; label: string }[];
    columns: { key: string; label: string }[];
    value: Record<string, Record<string, Level>>;
    onChange?: (column: string, module: string, level: Level) => void;
    /** Columns shown but not editable (e.g. owner). */
    readOnly?: string[];
}) {
    const { t } = useTrans();

    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full min-w-[32rem] text-sm">
                <thead className="bg-surface-2/60 text-xs text-muted-foreground">
                    <tr>
                        <th className="px-3 py-2 text-left font-medium">{t('Module')}</th>
                        {columns.map((c) => (
                            <th key={c.key} className="px-3 py-2 text-center font-medium">
                                {c.label}
                                <span className="mt-0.5 block text-[10px] font-normal">{t('View · Manage')}</span>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {modules.map((m) => (
                        <tr key={m.key} className="border-t">
                            <td className="px-3 py-2 font-medium">{t(m.label)}</td>
                            {columns.map((c) => {
                                const level = value[c.key]?.[m.key] ?? null;
                                const locked = !onChange || readOnly.includes(c.key);

                                return (
                                    <td key={c.key} className="px-3 py-2">
                                        <div className="flex items-center justify-center gap-4">
                                            <Checkbox
                                                checked={level !== null}
                                                disabled={locked}
                                                aria-label={t(':module: view (:role)', { module: t(m.label), role: c.label })}
                                                onCheckedChange={(on) => onChange?.(c.key, m.key, on ? (level ?? 'view') : null)}
                                            />
                                            <Checkbox
                                                checked={level === 'manage'}
                                                disabled={locked}
                                                aria-label={t(':module: manage (:role)', { module: t(m.label), role: c.label })}
                                                onCheckedChange={(on) => onChange?.(c.key, m.key, on ? 'manage' : level ? 'view' : null)}
                                            />
                                        </div>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
