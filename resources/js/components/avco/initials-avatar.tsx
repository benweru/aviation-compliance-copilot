export function InitialsAvatar({
    initials,
    title,
}: {
    initials: string;
    title?: string;
}) {
    return (
        <span
            title={title}
            className="flex size-7 items-center justify-center rounded-full border border-[#E3E6EB] bg-white text-[11px] font-medium text-primary"
        >
            {initials}
        </span>
    );
}
