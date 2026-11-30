const getDisplayTimezone = () => {
    if (typeof document !== 'undefined') {
        const meta = document.querySelector('meta[name="app-display-timezone"]');
        if (meta && meta.content) {
            return meta.content;
        }
    }
    return 'Asia/Makassar';
};

const pad2 = (n) => String(n).padStart(2, '0');

const isValidCalendarDate = (year, month, day) => {
    if (!Number.isInteger(year) || !Number.isInteger(month) || !Number.isInteger(day)) {
        return false;
    }
    if (year < 1900 || year > 2100 || month < 1 || month > 12 || day < 1 || day > 31) {
        return false;
    }
    const d = new Date(year, month - 1, day);
    return d.getFullYear() === year && d.getMonth() === month - 1 && d.getDate() === day;
};

/**
 * Mengurai berbagai input tanggal (dd/mm/yyyy, ISO yyyy-mm-dd, Date, timestamp) menjadi ISO yyyy-mm-dd.
 * Mengembalikan '' jika kosong atau tidak valid (mis. 31/02/2008).
 */
export function parseDate(value) {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    if (value instanceof Date) {
        if (Number.isNaN(value.getTime())) return '';
        return `${value.getFullYear()}-${pad2(value.getMonth() + 1)}-${pad2(value.getDate())}`;
    }

    if (typeof value === 'number') {
        if (!Number.isFinite(value)) return '';
        const d = new Date(value);
        if (Number.isNaN(d.getTime())) return '';
        return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
    }

    const str = String(value).trim();
    if (!str || str.startsWith('0000-00-00') || str.startsWith('00/00/0000')) {
        return '';
    }

    // Format pengguna dd/mm/yyyy (atau d/m/yyyy)
    const dmy = str.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    if (dmy) {
        const day = parseInt(dmy[1], 10);
        const month = parseInt(dmy[2], 10);
        const year = parseInt(dmy[3], 10);
        if (!isValidCalendarDate(year, month, day)) return '';
        return `${year}-${pad2(month)}-${pad2(day)}`;
    }

    // Format ISO yyyy-mm-dd (tanpa pergeseran UTC)
    const isoDateOnly = str.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
    if (isoDateOnly) {
        const year = parseInt(isoDateOnly[1], 10);
        const month = parseInt(isoDateOnly[2], 10);
        const day = parseInt(isoDateOnly[3], 10);
        if (!isValidCalendarDate(year, month, day)) return '';
        return `${year}-${pad2(month)}-${pad2(day)}`;
    }

    // Timestamp ISO / datetime string
    const isoWithTime = str.match(/^(\d{4})-(\d{1,2})-(\d{1,2})[T\s]/);
    if (isoWithTime) {
        const hasOffset = /(Z|[+-]\d{2}:?\d{2})$/i.test(str);
        if (!hasOffset) {
            const year = parseInt(isoWithTime[1], 10);
            const month = parseInt(isoWithTime[2], 10);
            const day = parseInt(isoWithTime[3], 10);
            return isValidCalendarDate(year, month, day) ? `${year}-${pad2(month)}-${pad2(day)}` : '';
        }
        const parsed = new Date(str);
        if (Number.isNaN(parsed.getTime())) return '';
        try {
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: getDisplayTimezone(),
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
            }).formatToParts(parsed);
            const get = (type) => parts.find((p) => p.type === type)?.value || '';
            return `${get('year')}-${get('month')}-${get('day')}`;
        } catch {
            return `${parsed.getFullYear()}-${pad2(parsed.getMonth() + 1)}-${pad2(parsed.getDate())}`;
        }
    }

    return '';
}

/**
 * Memformat tanggal ke dd/mm/yyyy (zero-padded). Aman dari pergeseran timezone UTC untuk tanggal kalender.
 */
export function formatDate(value, fallback = '-') {
    const iso = parseDate(value);
    if (!iso) return fallback;
    const [year, month, day] = iso.split('-');
    return `${day}/${month}/${year}`;
}

/**
 * Mengurai input dd/mm/yyyy HH:mm atau yyyy-mm-ddTHH:mm menjadi yyyy-mm-ddTHH:mm.
 */
export function parseDateTime(value) {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    if (value instanceof Date) {
        if (Number.isNaN(value.getTime())) return '';
        return `${value.getFullYear()}-${pad2(value.getMonth() + 1)}-${pad2(value.getDate())}T${pad2(value.getHours())}:${pad2(value.getMinutes())}`;
    }

    const str = String(value).trim();
    if (!str) return '';

    const dmyHm = str.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})\s+(\d{1,2}):(\d{2})$/);
    if (dmyHm) {
        const day = parseInt(dmyHm[1], 10);
        const month = parseInt(dmyHm[2], 10);
        const year = parseInt(dmyHm[3], 10);
        const hour = parseInt(dmyHm[4], 10);
        const minute = parseInt(dmyHm[5], 10);
        if (!isValidCalendarDate(year, month, day) || hour < 0 || hour > 23 || minute < 0 || minute > 59) {
            return '';
        }
        return `${year}-${pad2(month)}-${pad2(day)}T${pad2(hour)}:${pad2(minute)}`;
    }

    const isoHm = str.match(/^(\d{4})-(\d{1,2})-(\d{1,2})[T\s](\d{1,2}):(\d{2})/);
    if (isoHm) {
        const year = parseInt(isoHm[1], 10);
        const month = parseInt(isoHm[2], 10);
        const day = parseInt(isoHm[3], 10);
        const hour = parseInt(isoHm[4], 10);
        const minute = parseInt(isoHm[5], 10);
        if (!isValidCalendarDate(year, month, day) || hour < 0 || hour > 23 || minute < 0 || minute > 59) {
            return '';
        }
        return `${year}-${pad2(month)}-${pad2(day)}T${pad2(hour)}:${pad2(minute)}`;
    }

    return '';
}

/**
 * Memformat tanggal & jam ke dd/mm/yyyy HH:mm (24 jam).
 */
export function formatDateTime(value, fallback = '-') {
    if (value === null || value === undefined || value === '') {
        return fallback;
    }

    if (typeof value === 'string') {
        const isoHm = value.trim().match(/^(\d{4})-(\d{1,2})-(\d{1,2})[T\s](\d{1,2}):(\d{2})$/);
        if (isoHm && !/(Z|[+-]\d{2}:?\d{2})$/i.test(value)) {
            const year = parseInt(isoHm[1], 10);
            const month = parseInt(isoHm[2], 10);
            const day = parseInt(isoHm[3], 10);
            const hour = parseInt(isoHm[4], 10);
            const minute = parseInt(isoHm[5], 10);
            if (!isValidCalendarDate(year, month, day) || hour < 0 || hour > 23 || minute < 0 || minute > 59) {
                return fallback;
            }
            return `${pad2(day)}/${pad2(month)}/${year} ${pad2(hour)}:${pad2(minute)}`;
        }
    }

    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) {
        return fallback;
    }

    try {
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: getDisplayTimezone(),
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).formatToParts(d);
        const get = (type) => parts.find((p) => p.type === type)?.value || '';
        const hour = get('hour') === '24' ? '00' : get('hour');
        return `${get('day')}/${get('month')}/${get('year')} ${hour}:${get('minute')}`;
    } catch {
        return `${pad2(d.getDate())}/${pad2(d.getMonth() + 1)}/${d.getFullYear()} ${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
    }
}

export default {
    parseDate,
    parseDateTime,
    formatDate,
    formatDateTime,
};
