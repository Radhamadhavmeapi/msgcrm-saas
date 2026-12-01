/** "919876543210" -> "+91 98765 43210" (Indian numbers), otherwise "+<digits>". */
export function formatPhone(phone: string | null | undefined): string {
    if (!phone) {
        return '';
    }

    const d = phone.replace(/\D/g, '');

    if (d.length === 12 && d.startsWith('91')) {
        return `+91 ${d.slice(2, 7)} ${d.slice(7)}`;
    }

    return `+${d}`;
}

/** "ABCD1234" -> "ABCD-1234" */
export function formatPairingCode(code: string): string {
    return code.length === 8 ? `${code.slice(0, 4)}-${code.slice(4)}` : code;
}
