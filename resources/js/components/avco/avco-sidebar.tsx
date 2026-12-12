import { Link, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    ChevronsUpDown,
    FileText,
    FlaskConical,
    Inbox,
    LogOut,
    Plus,
    Settings,
    ShieldCheck,
    UserCog,
    X,
    type LucideIcon,
} from 'lucide-react';
import { Wordmark } from '@/components/avco/wordmark';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { cn } from '@/lib/utils';

type Item = { title: string; href: string; icon: LucideIcon };

const inspectorItems: Item[] = [
    { title: 'Queue', href: '/queue', icon: Inbox },
    { title: 'Applications', href: '/applications', icon: FileText },
    { title: 'Regulations', href: '/regulations', icon: BookOpen },
    { title: 'Audit trail', href: '/audit', icon: ShieldCheck },
    { title: 'Evaluation', href: '/evaluation', icon: FlaskConical },
];

const applicantItems: Item[] = [
    { title: 'My applications', href: '/applications', icon: FileText },
    { title: 'New application', href: '/applications/create', icon: Plus },
];

/**
 * Left navigation. Collapsed to icons by default; expands on hover or focus
 * and floats over the page (the layout passes that state into SidebarProvider).
 */
export function AvcoSidebar({
    onMenuOpenChange,
    ...props
}: Pick<
    React.ComponentProps<'div'>,
    'onMouseEnter' | 'onMouseLeave' | 'onFocus' | 'onBlur'
> & {
    onMenuOpenChange?: (open: boolean) => void;
}) {
    const { auth, ai } = usePage().props;
    const { url } = usePage();
    const user = auth.user;
    const { state, isMobile, setOpenMobile } = useSidebar();
    const items = user?.is_inspector
        ? [
              ...inspectorItems,
              ...(user.is_admin
                  ? [
                        {
                            title: 'Inspectors',
                            href: '/admin/inspectors',
                            icon: UserCog,
                        },
                    ]
                  : []),
          ]
        : applicantItems;
    const expanded = state === 'expanded';

    const isActive = (href: string) =>
        url === href ||
        (href !== '/applications' && url.startsWith(href + '/')) ||
        (href === '/queue' && url.startsWith('/review/')) ||
        (href === '/applications' &&
            url.startsWith('/applications') &&
            !url.startsWith('/applications/create'));

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            overlay
            className="border-r-0"
            {...props}
        >
            <SidebarHeader className="h-16 flex-row items-center justify-between gap-2 px-3">
                <Link href="/" className="flex min-w-0 items-center gap-2 pl-1">
                    {expanded ? (
                        <Wordmark />
                    ) : (
                        <Wordmark className="text-[15px]" />
                    )}
                </Link>
                {isMobile && (
                    <button
                        type="button"
                        onClick={() => setOpenMobile(false)}
                        aria-label="Close navigation"
                        className="avco-btn flex size-11 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <X className="size-5" />
                    </button>
                )}
            </SidebarHeader>

            <SidebarContent>
                <nav aria-label="Primary">
                    <SidebarGroup className="gap-1">
                        <SidebarMenu className="gap-1">
                            {items.map((item) => {
                                const active = isActive(item.href);

                                return (
                                    <SidebarMenuItem key={item.href}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={active}
                                            tooltip={
                                                expanded
                                                    ? undefined
                                                    : item.title
                                            }
                                            className={cn(
                                                'avco-nav-item relative h-11 min-h-11 text-[14px] text-muted-foreground data-[active=true]:bg-white data-[active=true]:text-primary',
                                                active &&
                                                    'before:absolute before:top-2 before:bottom-2 before:left-0 before:w-0.5 before:rounded-full before:bg-ring',
                                            )}
                                        >
                                            <Link
                                                href={item.href}
                                                prefetch="hover"
                                                aria-current={
                                                    active ? 'page' : undefined
                                                }
                                            >
                                                <item.icon />
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                </nav>
            </SidebarContent>

            <SidebarFooter className="gap-3 pb-4">
                {expanded && (
                    <p
                        className={cn(
                            'px-2 text-[12px] leading-4',
                            ai.online
                                ? 'text-muted-foreground'
                                : 'text-warning',
                        )}
                    >
                        {ai.label}
                    </p>
                )}
                {user && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <DropdownMenu onOpenChange={onMenuOpenChange}>
                                <DropdownMenuTrigger asChild>
                                    <SidebarMenuButton
                                        size="lg"
                                        className="data-[state=open]:bg-sidebar-accent"
                                    >
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-accent text-[12px] font-medium text-primary">
                                            {user.initials}
                                        </span>
                                        <span className="grid flex-1 text-left leading-tight">
                                            <span className="truncate text-[14px] font-medium">
                                                {user.name}
                                            </span>
                                            <span className="truncate text-[12px] text-muted-foreground capitalize">
                                                {user.role}
                                            </span>
                                        </span>
                                        <ChevronsUpDown className="ml-auto size-4 text-muted-foreground" />
                                    </SidebarMenuButton>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    side={isMobile ? 'top' : 'right'}
                                    align={isMobile ? 'start' : 'end'}
                                    collisionPadding={12}
                                    className="w-[min(18rem,calc(100vw-24px))] min-w-56 rounded-lg"
                                >
                                    <DropdownMenuLabel className="font-normal">
                                        <div className="text-[14px] font-medium">
                                            {user.name}
                                        </div>
                                        <div className="text-[13px] break-all text-muted-foreground">
                                            {user.email}
                                        </div>
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href="/settings/profile"
                                            className="cursor-pointer"
                                        >
                                            <Settings className="mr-2" />
                                            Settings
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href="/logout"
                                            method="post"
                                            as="button"
                                            className="w-full cursor-pointer"
                                            onClick={() => router.flushAll()}
                                        >
                                            <LogOut className="mr-2" />
                                            Log out
                                        </Link>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
            </SidebarFooter>
        </Sidebar>
    );
}
