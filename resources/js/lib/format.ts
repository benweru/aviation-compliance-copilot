const dateFormatter = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'Africa/Nairobi',
});
const dateTimeFormatter = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Africa/Nairobi',
});

export const formatDate = (iso?: string | null) =>
    iso ? dateFormatter.format(new Date(iso)) : '';

export const formatDateTime = (iso?: string | null) =>
    iso ? `${dateTimeFormatter.format(new Date(iso))} EAT` : '';

export const formatHours = (value?: number | null) =>
    value === null || value === undefined
        ? '–'
        : `${Number(value).toLocaleString('en-GB', { maximumFractionDigits: 1 })} h`;
