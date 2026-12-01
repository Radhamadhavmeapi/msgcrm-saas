import { useTrans } from '@/hooks/use-trans';

/** Translated labels for DataTable's toolbar and selection. */
export function useTableLabels() {
    const { t } = useTrans();

    return {
        labels: { columns: t('Columns'), views: t('Saved views'), saveView: t('Save current view'), viewName: t('Name this view'), noViews: t('No saved views yet'), export: t('Export CSV') },
        selectLabel: t('Select row'),
        selectAllLabel: t('Select all'),
        selectedLabel: (n: number) => t(':count selected', { count: n }),
    };
}
