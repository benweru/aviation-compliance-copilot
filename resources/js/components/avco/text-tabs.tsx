import { Link } from '@inertiajs/react';
import type { KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';

export type TextTab = {
    key: string;
    label: string;
    count?: number | string;
    href?: string;
};

export function tabButtonId(key: string): string {
    return `tab-${key}`;
}

export function tabPanelId(key: string): string {
    return `panel-${key}`;
}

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
    const links = tabs.some((tab) => tab.href);

    const onKeyDown = (
        event: KeyboardEvent<HTMLButtonElement>,
        index: number,
    ) => {
        let next: number | null = null;
        if (event.key === 'ArrowRight') {
            next = (index + 1) % tabs.length;
        } else if (event.key === 'ArrowLeft') {
            next = (index - 1 + tabs.length) % tabs.length;
        } else if (event.key === 'Home') {
            next = 0;
        } else if (event.key === 'End') {
            next = tabs.length - 1;
        }
        if (next === null) {
            return;
        }
        event.preventDefault();
        const tab = tabs[next];
        onSelect?.(tab.key);
        document.getElementById(tabButtonId(tab.key))?.focus();
    };

    return (
        <div
            className="avco-tabs-scroll -mx-4 flex min-h-11 snap-x snap-mandatory gap-4 overflow-x-auto px-4 text-[15px] whitespace-nowrap sm:mx-0 sm:gap-6 sm:px-0 xl:gap-8"
            role={links ? undefined : 'tablist'}
        >
            {tabs.map((tab, index) => {
                const isActive = tab.key === active;
                const className = cn(
                    'inline-flex min-h-11 shrink-0 snap-start items-center pt-2 pb-3 transition-colors',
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
                        aria-current={isActive ? 'page' : undefined}
                    >
                        {content}
                    </Link>
                ) : (
                    <button
                        key={tab.key}
                        id={tabButtonId(tab.key)}
                        type="button"
                        className={className}
                        role="tab"
                        aria-selected={isActive}
                        aria-controls={tabPanelId(tab.key)}
                        tabIndex={isActive ? 0 : -1}
                        onClick={() => onSelect?.(tab.key)}
                        onKeyDown={(event) => onKeyDown(event, index)}
                    >
                        {content}
                    </button>
                );
            })}
        </div>
    );
}
