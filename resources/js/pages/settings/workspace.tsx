import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';

type Props = {
    settings: { id: number; name: string; timezone: string };
    timezones: string[];
    canUpdate: boolean;
};

export default function WorkspaceSettings({ settings, timezones, canUpdate }: Props) {
    const { t } = useTrans();
    const [timezone, setTimezone] = useState(settings.timezone);

    return (
        <>
            <Head title={t('Workspace settings')} />
            <div className="space-y-6">
                <Heading variant="small" title="Workspace" description="Name and time zone used for schedules and reports" />
                <Form action="/settings/workspace" method="patch" options={{ preserveScroll: true }} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">{t('Workspace name')}</Label>
                                <Input id="name" name="name" defaultValue={settings.name} required maxLength={100} disabled={!canUpdate} />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="timezone">{t('Time zone')}</Label>
                                <input type="hidden" name="timezone" value={timezone} />
                                <Select value={timezone} onValueChange={setTimezone} disabled={!canUpdate}>
                                    <SelectTrigger id="timezone" className="w-full sm:w-80">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent className="max-h-72">
                                        {timezones.map((tz) => (
                                            <SelectItem key={tz} value={tz}>
                                                {tz.replaceAll('_', ' ')}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.timezone} />
                            </div>
                            {canUpdate ? (
                                <Button disabled={processing}>
                                    {processing && <Spinner />}
                                    {t('Save')}
                                </Button>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {t('Only owners and admins can change workspace settings.')}
                                </p>
                            )}
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

WorkspaceSettings.layout = {
    breadcrumbs: [{ title: 'Settings', href: '/settings/workspace' }],
};
