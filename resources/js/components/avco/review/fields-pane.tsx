import { cn } from '@/lib/utils';
import type { FieldRow } from '@/types/avco';

export function FieldsPane({ fields }: { fields: FieldRow[] }) {
    const readByAi = fields.some((row) => row.mode === 'ai');
    const readFromPrint = fields.some((row) => row.mode === 'known_fields');
    const sourceNote = readByAi
        ? 'Read by AI'
        : readFromPrint
          ? "Read from the synthetic document's printed values (AI offline)"
          : null;

    return (
        <div>
            {/* border-separate so the zebra cells can keep their rounded corners */}
            <table className="w-full table-fixed border-separate border-spacing-0 text-[14px] leading-5">
                <thead>
                    <tr className="h-8 text-left text-[13px] text-muted-foreground">
                        <th className="w-[34%] pr-2 pl-3 font-normal sm:w-[190px]">
                            Field
                        </th>
                        <th className="pr-2 font-normal">Extracted</th>
                        <th className="pr-3 font-normal">
                            Declared or on file
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {fields.map((row, index) => {
                        const zebra = index % 2 === 0;

                        return (
                            <tr
                                key={`${row.label}-${index}`}
                                className="h-[52px]"
                            >
                                <td
                                    className={cn(
                                        'w-[34%] rounded-l-lg py-2 pr-2 pl-3 align-middle text-muted-foreground sm:w-[190px]',
                                        zebra && 'bg-muted',
                                        row.status === 'mismatch' &&
                                            'shadow-[inset_3px_0_0_#B42318]',
                                    )}
                                >
                                    {row.label}
                                </td>
                                <td
                                    className={cn(
                                        'py-2 pr-2 align-middle font-medium [overflow-wrap:anywhere]',
                                        zebra && 'bg-muted',
                                    )}
                                >
                                    <ExtractedValue row={row} />
                                </td>
                                <td
                                    className={cn(
                                        'rounded-r-lg py-2 pr-3 align-middle [overflow-wrap:anywhere]',
                                        zebra && 'bg-muted',
                                        row.status === 'mismatch' &&
                                            'font-medium text-destructive',
                                    )}
                                >
                                    <DeclaredValue row={row} />
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
            {sourceNote && (
                <p className="mt-4 text-[13px] leading-5 text-muted-foreground">
                    {sourceNote}
                </p>
            )}
        </div>
    );
}

function ExtractedValue({ row }: { row: FieldRow }) {
    if (row.status === 'missing') {
        return (
            <span className="font-normal text-muted-foreground">
                Not readable
            </span>
        );
    }

    if (row.extracted === null) {
        return <span className="font-normal text-muted-foreground">–</span>;
    }

    return (
        <>
            {row.extracted}
            {row.status === 'low' && row.note && (
                <div className="text-[13px] leading-5 font-normal text-warning">
                    {row.note}
                </div>
            )}
        </>
    );
}

function DeclaredValue({ row }: { row: FieldRow }) {
    return (
        <>
            {row.declared === null ? (
                <span className="font-normal text-muted-foreground">–</span>
            ) : (
                row.declared
            )}
            {row.status === 'mismatch' && row.note && (
                <div className="text-[13px] leading-5 font-normal">
                    {row.note}
                </div>
            )}
        </>
    );
}
