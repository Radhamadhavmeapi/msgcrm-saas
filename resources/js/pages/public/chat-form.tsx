import { Head, useForm } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTrans } from '@/hooks/use-trans';

type Props = { form: { slug: string; title: string; description: string | null; button: string | null; consent: string | null; fields: { key: string; label: string; required: boolean }[] } };

/** Public chat form: saves the visitor as a contact, then opens WhatsApp with a prefilled message. */
export default function ChatForm({ form }: Props) {
    const { t } = useTrans();
    const f = useForm<{ phone: string; consent: boolean; website: string; data: Record<string, string> }>({ phone: '', consent: false, website: '', data: {} });
    const errors = f.errors as Record<string, string | undefined>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        f.post(`/f/${form.slug}`);
    };

    return (
        <div className="flex min-h-svh items-center justify-center bg-[#efeae2] p-4 dark:bg-[#0b141a]">
            <Head title={form.title} />
            <form onSubmit={submit} className="grid w-full max-w-md gap-4 rounded-3xl bg-card p-6 text-card-foreground shadow-xl">
                <div className="flex items-center gap-3">
                    <span className="flex size-11 items-center justify-center rounded-full bg-[#25D366] text-white">
                        <MessageCircle className="size-6" />
                    </span>
                    <div>
                        <h1 className="text-lg font-semibold">{form.title}</h1>
                        {form.description && <p className="text-sm text-muted-foreground">{form.description}</p>}
                    </div>
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="cf-phone">{t('WhatsApp number')}</Label>
                    <Input id="cf-phone" inputMode="tel" autoComplete="tel" value={f.data.phone} onChange={(e) => f.setData('phone', e.target.value)} placeholder="+91 98765 43210" required />
                    <InputError message={errors.phone} />
                </div>
                {form.fields.map((fl) => (
                    <div key={fl.key} className="grid gap-1.5">
                        <Label htmlFor={`cf-${fl.key}`}>
                            {fl.label}
                            {fl.required && ' *'}
                        </Label>
                        {fl.key === 'message' ? (
                            <Textarea id={`cf-${fl.key}`} rows={3} value={f.data.data[fl.key] ?? ''} onChange={(e) => f.setData('data', { ...f.data.data, [fl.key]: e.target.value })} required={fl.required} />
                        ) : (
                            <Input id={`cf-${fl.key}`} type={fl.key === 'email' ? 'email' : 'text'} value={f.data.data[fl.key] ?? ''} onChange={(e) => f.setData('data', { ...f.data.data, [fl.key]: e.target.value })} required={fl.required} />
                        )}
                        <InputError message={errors[`data.${fl.key}`]} />
                    </div>
                ))}
                <input type="text" name="website" tabIndex={-1} autoComplete="off" className="hidden" value={f.data.website} onChange={(e) => f.setData('website', e.target.value)} aria-hidden />
                <label className="flex items-start gap-2 text-xs text-muted-foreground">
                    <Checkbox checked={f.data.consent} onCheckedChange={(v) => f.setData('consent', v === true)} className="mt-0.5" />
                    {form.consent || t('I agree to receive WhatsApp messages from this business. I can reply STOP anytime.')}
                </label>
                <InputError message={errors.consent} />
                <Button type="submit" className="bg-[#25D366] text-white hover:bg-[#1ebe5b]" disabled={f.processing || !f.data.consent}>
                    {form.button || t('Continue on WhatsApp')}
                </Button>
            </form>
        </div>
    );
}
