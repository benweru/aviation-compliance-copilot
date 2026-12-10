import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { AvcoSidebar } from '@/components/avco/avco-sidebar';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

/**
 * The signed-in shell: hover-to-expand sidebar on the left, page on the right.
 * Flash messages from the server ("success" / "error") show as toasts.
 */
export default function AppLayout({
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const [hovered, setHovered] = useState(false);
    const closeTimer = useRef<number | null>(null);
    const { flash } = usePage().props;

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }
        if (flash?.error) {
            toast.error(flash.error);
        }
    }, [flash?.success, flash?.error]);

    const open = () => {
        if (closeTimer.current) {
            window.clearTimeout(closeTimer.current);
        }
        setHovered(true);
    };
    // A short delay stops the sidebar flickering when the pointer grazes its edge.
    const close = () => {
        closeTimer.current = window.setTimeout(() => setHovered(false), 120);
    };

    return (
        <SidebarProvider open={hovered} onOpenChange={setHovered} persist={false}>
            <AvcoSidebar onMouseEnter={open} onMouseLeave={close} />
            <SidebarInset className="min-w-0">
                <div className="p-3 md:hidden">
                    <SidebarTrigger />
                </div>
                {children}
            </SidebarInset>
        </SidebarProvider>
    );
}
