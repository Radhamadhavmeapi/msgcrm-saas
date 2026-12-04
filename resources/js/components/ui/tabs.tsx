import * as TabsPrimitive from '@radix-ui/react-tabs';
import * as React from 'react';
import { cn } from '@/lib/utils';

function Tabs({ className, ...props }: React.ComponentProps<typeof TabsPrimitive.Root>) {
    return <TabsPrimitive.Root data-slot="tabs" className={cn('flex flex-col gap-2', className)} {...props} />;
}

function TabsList({ className, ...props }: React.ComponentProps<typeof TabsPrimitive.List>) {
    return (
        <TabsPrimitive.List
            data-slot="tabs-list"
            className={cn('inline-flex h-9 w-fit items-center justify-center rounded-lg bg-muted p-[3px] text-muted-foreground', className)}
            {...props}
        />
    );
}

function TabsTrigger({ className, ...props }: React.ComponentProps<typeof TabsPrimitive.Trigger>) {
    return (
        <TabsPrimitive.Trigger
            data-slot="tabs-trigger"
            className={cn(
                "nav-item inline-flex h-[calc(100%-1px)] flex-1 items-center justify-center gap-1.5 rounded-md border border-transparent px-2 py-1 text-sm font-medium whitespace-nowrap text-foreground transition-[color,box-shadow] focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-1 disabled:pointer-events-none disabled:opacity-50 data-[state=active]:bg-background data-[state=active]:shadow-sm dark:text-muted-foreground dark:data-[state=active]:border-input dark:data-[state=active]:bg-input/30 dark:data-[state=active]:text-foreground [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
                className,
            )}
            {...props}
        />
    );
}

/**
 * A tab row that never makes its container wider: it scrolls sideways inside its own strip, with fade edges where
 * more tabs are hidden, and keeps the active tab in view (on mount and whenever it changes).
 */
function ScrollTabsList({ className, children, ...props }: React.ComponentProps<typeof TabsPrimitive.List>) {
    const strip = React.useRef<HTMLDivElement>(null);
    const [edges, setEdges] = React.useState({ left: false, right: false });

    const update = React.useCallback(() => {
        const el = strip.current;
        if (!el) return;
        setEdges({ left: el.scrollLeft > 2, right: el.scrollLeft + el.clientWidth < el.scrollWidth - 2 });
    }, []);

    const reveal = React.useCallback(() => {
        const el = strip.current;
        const active = el?.querySelector<HTMLElement>('[role="tab"][data-state="active"]');
        if (!el || !active) return;
        const left = active.offsetLeft - 24;
        const right = active.offsetLeft + active.offsetWidth + 24;
        if (left < el.scrollLeft) el.scrollLeft = Math.max(0, left);
        else if (right > el.scrollLeft + el.clientWidth) el.scrollLeft = right - el.clientWidth;
        update();
    }, [update]);

    React.useEffect(() => {
        const el = strip.current;
        if (!el) return;
        reveal();
        const ro = new ResizeObserver(update);
        ro.observe(el);
        const mo = new MutationObserver(reveal);
        mo.observe(el, { subtree: true, attributes: true, attributeFilter: ['data-state'] });

        return () => {
            ro.disconnect();
            mo.disconnect();
        };
    }, [reveal, update]);

    const fade = `linear-gradient(to right, ${edges.left ? 'transparent' : '#000'} 0, #000 28px, #000 calc(100% - 28px), ${edges.right ? 'transparent' : '#000'} 100%)`;

    return (
        <div
            ref={strip}
            onScroll={update}
            data-slot="tabs-strip"
            data-overflow-left={edges.left || undefined}
            data-overflow-right={edges.right || undefined}
            className="max-w-full min-w-0 overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
            style={{ maskImage: fade, WebkitMaskImage: fade }}
        >
            <TabsList className={cn('w-max justify-start', className)} {...props}>
                {children}
            </TabsList>
        </div>
    );
}

function TabsContent({ className, ...props }: React.ComponentProps<typeof TabsPrimitive.Content>) {
    return <TabsPrimitive.Content data-slot="tabs-content" className={cn('flex-1 outline-none', className)} {...props} />;
}

export { ScrollTabsList, Tabs, TabsContent, TabsList, TabsTrigger };
