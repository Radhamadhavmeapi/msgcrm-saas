import type { LucideIcon } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader } from '@/components/ui/card';

export function StatCard({ label, value, sub, icon: Icon }: { label: string; value: string | number; sub?: string; icon: LucideIcon }) {
    return (
        <Card className="gap-2 py-5">
            <CardHeader className="flex flex-row items-center justify-between px-5">
                <CardDescription className="font-medium">{label}</CardDescription>
                <div className="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <Icon className="size-4" />
                </div>
            </CardHeader>
            <CardContent className="px-5">
                <p className="text-2xl font-semibold tabular-nums">{value}</p>
                {sub && <p className="text-xs text-muted-foreground">{sub}</p>}
            </CardContent>
        </Card>
    );
}
