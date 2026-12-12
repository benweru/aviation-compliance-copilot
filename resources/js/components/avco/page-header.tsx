import type { ReactNode } from 'react';

export function PageHeader({
    title,
    description,
    action,
}: {
    title: ReactNode;
    description?: ReactNode;
    action?: ReactNode;
}) {
    return (
        <div className="avco-enter flex min-w-0 flex-col gap-4 sm:flex-row sm:items-end sm:justify-between sm:gap-6">
            <div className="min-w-0">
                <h1 className="text-[22px] leading-8 font-semibold tracking-[-0.015em] break-words sm:text-[24px]">
                    {title}
                </h1>
                {description && (
                    <p className="mt-1 text-[15px] break-words text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {action && (
                <div className="w-full shrink-0 sm:w-auto [&_a]:w-full sm:[&_a]:w-auto [&_button]:min-h-11 [&_button]:w-full sm:[&_button]:w-auto">
                    {action}
                </div>
            )}
        </div>
    );
}
