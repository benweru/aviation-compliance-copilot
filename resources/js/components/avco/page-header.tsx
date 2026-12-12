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
        <div className="avco-enter flex items-end justify-between gap-6">
            <div>
                <h1 className="text-[24px] leading-8 font-semibold tracking-[-0.015em]">
                    {title}
                </h1>
                {description && (
                    <p className="mt-1 text-[15px] text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {action}
        </div>
    );
}
