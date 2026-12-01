import { animate, motion, useInView, useReducedMotion } from 'motion/react';
import * as React from 'react';
import { cn } from '@/lib/utils';

/** Fade + slight rise when a page mounts. */
function PageTransition({ children, className }: { children: React.ReactNode; className?: string }) {
    const reduce = useReducedMotion();

    return (
        <motion.div
            initial={reduce ? false : { opacity: 0, y: 8 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.28, ease: [0.2, 0.7, 0.3, 1] }}
            className={className}
        >
            {children}
        </motion.div>
    );
}

const staggerParent = {
    hidden: {},
    show: { transition: { staggerChildren: 0.05, delayChildren: 0.04 } },
};
const staggerChild = {
    hidden: { opacity: 0, y: 10 },
    show: { opacity: 1, y: 0, transition: { duration: 0.32, ease: [0.2, 0.7, 0.3, 1] as const } },
};

/** Children wrapped in <StaggerItem> enter one after another. */
function Stagger({ children, className }: { children: React.ReactNode; className?: string }) {
    const reduce = useReducedMotion();

    return (
        <motion.div variants={staggerParent} initial={reduce ? 'show' : 'hidden'} animate="show" className={className}>
            {children}
        </motion.div>
    );
}

function StaggerItem({ children, className }: { children: React.ReactNode; className?: string }) {
    return (
        <motion.div variants={staggerChild} className={cn('min-w-0', className)}>
            {children}
        </motion.div>
    );
}

/** Animated number (tabular). Formats with the given formatter. */
function CountUp({ value, format = (n) => Math.round(n).toLocaleString(), className }: { value: number; format?: (n: number) => string; className?: string }) {
    const ref = React.useRef<HTMLSpanElement>(null);
    const inView = useInView(ref, { once: true });
    const reduce = useReducedMotion();

    React.useEffect(() => {
        const el = ref.current;

        if (!el) {
            return;
        }

        if (reduce || !inView) {
            el.textContent = format(value);

            return;
        }

        const controls = animate(0, value, {
            duration: 0.9,
            ease: [0.2, 0.7, 0.3, 1],
            onUpdate: (n) => (el.textContent = format(n)),
        });

        return () => controls.stop();
    }, [value, inView, reduce, format]);

    return (
        <span ref={ref} className={cn('tabular', className)}>
            {format(reduce ? value : 0)}
        </span>
    );
}

export { CountUp, PageTransition, Stagger, StaggerItem };
