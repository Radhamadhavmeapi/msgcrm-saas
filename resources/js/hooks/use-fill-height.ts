import { useEffect, useRef, useState } from 'react';
import { safeAreaBottom } from '@/lib/device';

/** Height that fills the viewport below the element's top edge (banners and headers vary), above the iPhone home bar. */
export function useFillHeight<T extends HTMLElement>(min = 480, bottomGap = 8) {
    const ref = useRef<T>(null);
    const [height, setHeight] = useState<number | null>(null);

    useEffect(() => {
        const update = () => {
            if (ref.current) {
                const top = ref.current.getBoundingClientRect().top + window.scrollY;
                setHeight(Math.max(min, window.innerHeight - top - bottomGap - safeAreaBottom()));
            }
        };

        update();
        const ro = new ResizeObserver(update);
        ro.observe(document.body);
        window.addEventListener('resize', update);

        return () => {
            ro.disconnect();
            window.removeEventListener('resize', update);
        };
    }, [min, bottomGap]);

    return { ref, style: height ? { height } : undefined };
}
