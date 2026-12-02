import type { ReactNode } from 'react';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

/** The one drawer used for quick looks across the admin (same width, header and scroll). */
export function DetailDrawer({ open, onClose, title, description, actions, children }: { open: boolean; onClose: () => void; title: ReactNode; description?: ReactNode; actions?: ReactNode; children: ReactNode }) {
    return (
        <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-xl" data-test="detail-drawer">
                <SheetHeader>
                    <SheetTitle>{title}</SheetTitle>
                    {description && <SheetDescription>{description}</SheetDescription>}
                </SheetHeader>
                {actions && <div className="flex flex-wrap gap-2 px-4">{actions}</div>}
                <div className="grid gap-5 px-4 pb-6">{children}</div>
            </SheetContent>
        </Sheet>
    );
}
