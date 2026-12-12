import { formatDateTime } from '@/lib/format';
import type { HistoryItem } from '@/types/avco';

type Props = {
    history: HistoryItem[];
    emptyLabel?: string;
};

export function HistoryTimeline({
    history,
    emptyLabel = 'Nothing recorded yet.',
}: Props) {
    if (history.length === 0) {
        return (
            <p className="mt-4 text-[15px] text-muted-foreground">
                {emptyLabel}
            </p>
        );
    }

    return (
        <ol className="mt-6">
            {history.map((item, index) => (
                <HistoryEntry
                    key={item.id}
                    item={item}
                    last={index === history.length - 1}
                />
            ))}
        </ol>
    );
}

function HistoryEntry({ item, last }: { item: HistoryItem; last: boolean }) {
    return (
        <li className="relative pl-6">
            {!last && (
                <span className="absolute top-2 bottom-0 left-[3px] w-px bg-[#EDEEF1]" />
            )}
            <span className="absolute top-1.5 left-0 size-2 rounded-full bg-[#EDEEF1]" />
            <div className={last ? undefined : 'pb-6'}>
                <p className="text-[15px] leading-6 font-medium break-words">
                    {item.to}
                </p>
                <p className="text-[13px] text-muted-foreground">
                    {item.actor} · {formatDateTime(item.at)}
                </p>
                {item.reason && (
                    <p className="mt-1 text-[15px] leading-6 break-words">
                        {item.reason}
                    </p>
                )}
            </div>
        </li>
    );
}
