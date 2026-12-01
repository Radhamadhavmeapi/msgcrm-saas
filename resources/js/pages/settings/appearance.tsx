import { Head, router, usePage } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTrans } from '@/hooks/use-trans';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    const { t } = useTrans();
    const { locales, locale } = usePage().props;

    return (
        <>
            <Head title={t('Appearance settings')} />

            <h1 className="sr-only">{t('Appearance settings')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Theme"
                    description="Choose light, dark, or follow your device"
                />
                <AppearanceTabs />
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Language"
                    description="Language for menus, buttons and messages"
                />
                <Select
                    value={locale}
                    onValueChange={(value) =>
                        router.post('/locale', { locale: value }, { preserveScroll: true })
                    }
                >
                    <SelectTrigger className="w-56" data-test="language-select">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(locales).map(([code, label]) => (
                            <SelectItem key={code} value={code}>
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: editAppearance(),
        },
    ],
};
