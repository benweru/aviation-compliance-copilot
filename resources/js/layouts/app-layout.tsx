import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { AvcoSidebar } from '@/components/avco/avco-sidebar';
import { Wordmark } from '@/components/avco/wordmark';
import {
    SidebarInset,
    SidebarProvider,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

/**
 * The signed-in shell: hover- or focus-to-expand sidebar on the left, page on the right.
 * Flash messages from the server ("success" / "error") show as toasts.
 */
export default function AppLayout({
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const [hovered, setHovered] = useState(false);
    const [menuOpen, setMenuOpen] = useState(false);
    const closeTimer = useRef<number | null>(null);
    const pointerInside = useRef(false);
    const { flash } = usePage().props;
    const flashRef = useRef(flash);
    flashRef.current = flash;

    useEffect(() => {
        const show = (
            message:
                | { success?: string | null; error?: string | null }
                | undefined,
        ) => {
            if (message?.success) {
                toast.success(message.success);
            }
            if (message?.error) {
                toast.error(message.error);
            }
        };

        // A full page load is not an Inertia visit, so it never emits "success".
        show(flashRef.current);

        return router.on('success', (event) => {
            show(event.detail.page.props.flash);
        });
    }, []);

    useEffect(() => {
        return () => {
            if (closeTimer.current) {
                window.clearTimeout(closeTimer.current);
            }
        };
    }, []);

    const open = () => {
        pointerInside.current = true;
        if (closeTimer.current) {
            window.clearTimeout(closeTimer.current);
            closeTimer.current = null;
        }
        setHovered(true);
    };
    // A short delay stops the sidebar flickering when the pointer grazes its edge.
    const close = () => {
        pointerInside.current = false;
        if (menuOpen) {
            return;
        }
        if (closeTimer.current) {
            window.clearTimeout(closeTimer.current);
        }
        closeTimer.current = window.setTimeout(() => {
            closeTimer.current = null;
            setHovered(false);
        }, 120);
    };

    const handleMenuOpenChange = (isOpen: boolean) => {
        setMenuOpen(isOpen);
        if (isOpen) {
            open();
        } else if (!pointerInside.current) {
            setHovered(false);
        }
    };

    const closeIfFocusLeft = (event: React.FocusEvent<HTMLDivElement>) => {
        const next = event.relatedTarget;
        if (next instanceof Node && event.currentTarget.contains(next)) {
            return;
        }
        // The account menu is portaled to document.body, outside the sidebar div.
        if (
            next instanceof Element &&
            next.closest('[data-slot="dropdown-menu-content"]')
        ) {
            return;
        }
        close();
    };

    return (
        <SidebarProvider
            open={hovered}
            onOpenChange={setHovered}
            persist={false}
        >
            <AvcoSidebar
                onMenuOpenChange={handleMenuOpenChange}
                onMouseEnter={open}
                onMouseLeave={close}
                onFocus={open}
                onBlur={closeIfFocusLeft}
            />
            <SidebarInset className="min-w-0 overflow-x-hidden">
                <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-3 border-b border-border bg-background/95 px-4 backdrop-blur-sm md:hidden">
                    <SidebarTrigger
                        className="size-11 shrink-0"
                        aria-label="Open navigation menu"
                    />
                    <Wordmark className="min-w-0 truncate text-[18px]" />
                </header>
                {children}
            </SidebarInset>
        </SidebarProvider>
    );
}
