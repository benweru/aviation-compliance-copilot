import {
    FileText,
    Minus,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
} from 'lucide-react';
import { useState } from 'react';
import { Collapsible, CollapsibleContent } from '@/components/ui/collapsible';
import { cn } from '@/lib/utils';
import type { DocumentItem } from '@/types/avco';

/** Collapsible document viewer: thumbnails on the left, the selected document with zoom. */
export function DocumentPanel({ documents }: { documents: DocumentItem[] }) {
    const [open, setOpen] = useState(true);
    const [index, setIndex] = useState(0);
    const [zoom, setZoom] = useState(100);
    const [imageMissing, setImageMissing] = useState(false);
    const current = documents[index];

    if (!open) {
        return (
            <section className="avco-surface flex h-14 w-full shrink-0 flex-row items-center gap-3 rounded-xl bg-muted px-3 lg:h-full lg:min-h-0 lg:w-14 lg:flex-col lg:px-0 lg:pt-4">
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="avco-btn flex size-11 items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground"
                    aria-label="Show documents"
                >
                    <PanelLeftOpen className="size-4" />
                </button>
                <FileText className="size-4 text-muted-foreground" />
            </section>
        );
    }

    return (
        <Collapsible open={open} onOpenChange={setOpen} asChild>
            <section className="avco-surface flex h-[min(55svh,460px)] min-h-0 w-full max-w-full shrink-0 flex-col overflow-hidden rounded-xl bg-muted lg:h-[min(70vh,560px)] lg:w-[552px]">
                <div className="flex h-14 items-center justify-between gap-2 px-3 sm:px-4">
                    <div className="flex min-w-0 items-center gap-2 text-[14px] font-medium">
                        <FileText className="size-4 shrink-0" />
                        <span className="truncate">
                            {current?.label ?? 'No documents'}
                        </span>
                        {current && (
                            <span className="shrink-0 font-normal whitespace-nowrap text-muted-foreground">
                                {index + 1} of {documents.length}
                            </span>
                        )}
                    </div>
                    <div className="flex shrink-0 items-center gap-1 text-[14px] text-muted-foreground">
                        <button
                            type="button"
                            className="avco-btn rounded-lg p-2 hover:bg-accent"
                            onClick={() => setZoom((z) => Math.max(50, z - 25))}
                            aria-label="Zoom out"
                        >
                            <Minus className="size-4" />
                        </button>
                        <span className="hidden w-11 text-center sm:inline">
                            {zoom}%
                        </span>
                        <button
                            type="button"
                            className="avco-btn rounded-lg p-2 hover:bg-accent"
                            onClick={() =>
                                setZoom((z) => Math.min(200, z + 25))
                            }
                            aria-label="Zoom in"
                        >
                            <Plus className="size-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="avco-btn ml-1 flex h-10 items-center gap-2 rounded-lg px-2 text-foreground hover:bg-accent sm:ml-2 sm:px-3"
                            aria-label="Collapse document panel"
                        >
                            <PanelLeftClose className="size-4" />
                            <span className="hidden sm:inline">Collapse</span>
                        </button>
                    </div>
                </div>
                <CollapsibleContent className="flex min-h-0 flex-1">
                    <div className="flex w-14 shrink-0 flex-col items-center gap-3 pt-2 sm:w-[72px]">
                        {documents.map((doc, i) => (
                            <button
                                key={doc.id}
                                type="button"
                                aria-current={i === index ? 'true' : undefined}
                                onClick={() => {
                                    setIndex(i);
                                    setImageMissing(false);
                                }}
                                className="flex flex-col items-center gap-1"
                            >
                                <span
                                    className={cn(
                                        'avco-surface avco-surface-interactive flex h-[52px] w-10 flex-col gap-1 rounded bg-white p-[5px]',
                                        i === index &&
                                            'ring-2 ring-primary ring-offset-2 ring-offset-muted',
                                    )}
                                >
                                    {Array.from({ length: 6 }).map((_, n) => (
                                        <span
                                            key={n}
                                            className="h-0.5 bg-[#D5D9DF]"
                                        />
                                    ))}
                                </span>
                                <span
                                    className={cn(
                                        'text-[12px]',
                                        i === index
                                            ? 'font-medium'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    {doc.short_label}
                                </span>
                            </button>
                        ))}
                    </div>
                    <div className="flex flex-1 items-start justify-center overflow-auto px-4 pb-6">
                        {current &&
                            (!current.available ||
                            (current.is_image && imageMissing) ? (
                                <p className="max-w-[320px] pt-16 text-center text-[14px] text-muted-foreground">
                                    This file is no longer on the server. It was
                                    uploaded before durable storage was enabled,
                                    so the applicant needs to submit it again.
                                </p>
                            ) : current.is_image ? (
                                <img
                                    src={current.url}
                                    alt={current.label}
                                    style={{
                                        width: `${(zoom / 100) * 380}px`,
                                    }}
                                    className="h-auto max-w-full rounded-sm shadow-[0_4px_16px_rgba(33,41,52,0.12)]"
                                    onError={() => setImageMissing(true)}
                                />
                            ) : (
                                <iframe
                                    src={current.url}
                                    title={current.label}
                                    sandbox=""
                                    className="h-[400px] w-full rounded-sm bg-white lg:h-[560px]"
                                />
                            ))}
                    </div>
                </CollapsibleContent>
            </section>
        </Collapsible>
    );
}
