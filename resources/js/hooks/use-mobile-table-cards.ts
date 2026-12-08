import { useEffect } from 'react';

/**
 * Phones (< 640 px): every table in the page becomes a stack of cards (CSS in app.css, `.tbl-cards`). Each cell gets
 * the column header as `data-label`, shown in front of the value. A table opts out with `data-keep-table`.
 */
export function useMobileTableCards() {
    useEffect(() => {
        const label = () => {
            document.querySelectorAll<HTMLTableElement>('main table:not([data-keep-table])').forEach((table) => {
                const heads = Array.from(table.querySelectorAll('thead tr:last-child th')).map((th) => (th.textContent ?? '').trim());
                if (!heads.length) return;
                table.classList.add('tbl-cards');
                table.querySelectorAll<HTMLTableRowElement>('tbody tr').forEach((tr) => {
                    let i = 0;
                    Array.from(tr.children).forEach((cell) => {
                        const text = heads[i] ?? '';
                        if (cell.getAttribute('data-label') !== text) cell.setAttribute('data-label', text);
                        i += Number((cell as HTMLTableCellElement).colSpan || 1);
                    });
                });
            });
        };
        let timer: ReturnType<typeof setTimeout> | null = null;
        const schedule = () => {
            if (timer) return;
            timer = setTimeout(() => {
                timer = null;
                label();
            }, 120);
        };
        label();
        const obs = new MutationObserver(schedule);
        obs.observe(document.body, { childList: true, subtree: true });
        return () => {
            obs.disconnect();
            if (timer) clearTimeout(timer);
        };
    }, []);
}
