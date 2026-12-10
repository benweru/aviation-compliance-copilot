import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type TextTab = {
    key: string;
    label: string;
    count?: number | string;
    href?: string;
};

/** Plain text tabs with an inset 2px navy underline on the active one. */
export function TextTabs({
    tabs,
    active,
    onSelect,
}: {
    tabs: TextTab[];
    active: string;
    onSelect?: (key: string) => void;
}) {
    return (
        <div className="flex h-12 gap-8 text-[15px]" role="tablist">
            {tabs.map((tab) => {
                const isActive = tab.key === active;
                const className = cn(
                    'h-12 pt-2 pb-3 transition-colors',
                    isActive
                        ? 'font-medium text-foreground shadow-[inset_0_-2px_0_#194271]'
                        : 'text-muted-foreground hover:text-foreground',
                );
                const content = (
                    <>
                        {tab.label}
                        {tab.count !== undefined && (
                            <span className="ml-1 text-[13px] font-normal text-muted-foreground">
                                {tab.count}
                            </span>
                        )}
                    </>
                );

                return tab.href ? (
                    <Link
                        key={tab.key}
                        href={tab.href}
                        preserveScroll
                        className={className}
                        role="tab"
                        aria-selected={isActive}
                    >
                        {content}
                    </Link>
                ) : (
                    <button
                        key={tab.key}
                        type="button"
                        className={className}
                        role="tab"
                        aria-selected={isActive}
                        onClick={() => onSelect?.(tab.key)}
                    >
                        {content}
                    </button>
                );
            })}
        </div>
    );
}
