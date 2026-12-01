/** Client copy of App\Support\Messaging\TemplateRenderer, for live previews. */
export type Vars = Record<string, string>;

export const SAMPLE_VARS: Vars = {
    name: 'Asha Sharma',
    first_name: 'Asha',
    phone: '+91 98765 43210',
    email: 'asha@example.com',
    company: 'Sharma Traders',
    date: new Intl.DateTimeFormat('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date()),
};

export function renderTemplate(text: string | null | undefined, vars: Vars, random: (max: number) => number = (max) => Math.floor(Math.random() * (max + 1))): string {
    if (!text) {
        return '';
    }

    let guarded = text.replace(/\{\{\s*([^{}]+?)\s*\}\}/g, (_, v: string) => `\u0001${v}\u0002`);

    while (/\{([^{}]*)\}/.test(guarded)) {
        guarded = guarded.replace(/\{([^{}]*)\}/, (_, body: string) => {
            const options = body.split('|');

            return options[random(options.length - 1)] ?? '';
        });
    }

    return guarded.replace(/\u0001([^\u0002]+)\u0002/g, (_, inner: string) => {
        const [key, fallback = ''] = inner.split(/\|(.*)/s);
        const value = vars[key.trim()] ?? '';

        return value !== '' ? value : fallback.trim();
    });
}

/** WhatsApp-style formatting for previews: *bold*, _italic_, ~strike~, ```mono```. Returns safe HTML. */
export function waFormat(text: string): string {
    const esc = text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    return esc
        .replace(/```([\s\S]+?)```/g, '<code>$1</code>')
        .replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?]|$)/g, '$1<strong>$2</strong>')
        .replace(/(^|[\s(])_([^_\n]+)_(?=[\s).,!?]|$)/g, '$1<em>$2</em>')
        .replace(/(^|[\s(])~([^~\n]+)~(?=[\s).,!?]|$)/g, '$1<s>$2</s>');
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let v = bytes / 1024;
    let i = 0;

    while (v >= 1024 && i < units.length - 1) {
        v /= 1024;
        i++;
    }

    return `${v.toFixed(v < 10 ? 1 : 0)} ${units[i]}`;
}
