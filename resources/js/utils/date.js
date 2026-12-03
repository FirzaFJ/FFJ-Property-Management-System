const INDONESIAN_TIME_ZONE = 'Asia/Jakarta';
const MILLISECONDS_PER_DAY = 24 * 60 * 60 * 1000;

const getCalendarDateParts = (dateString) => {
  if (typeof dateString !== 'string') return null;

  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(dateString);
  if (!match) return null;

  const [, yearString, monthString, dayString] = match;
  const year = Number(yearString);
  const month = Number(monthString);
  const day = Number(dayString);
  const date = new Date(Date.UTC(year, month - 1, day));

  if (
    Number.isNaN(date.getTime()) ||
    date.getUTCFullYear() !== year ||
    date.getUTCMonth() !== month - 1 ||
    date.getUTCDate() !== day
  ) {
    return null;
  }

  return { year, month, day };
};

export const formatIndonesianDate = (dateString) => {
  const parts = getCalendarDateParts(dateString);
  if (!parts) return '-';

  const date = new Date(Date.UTC(parts.year, parts.month - 1, parts.day));

  return new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(date);
};

export const getIndonesiaDateString = (date = new Date()) => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: INDONESIAN_TIME_ZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date);
  const dateParts = Object.fromEntries(parts.map(({ type, value }) => [type, value]));

  return `${dateParts.year}-${dateParts.month}-${dateParts.day}`;
};

export const getCalendarDayDifference = (startDate, endDate) => {
  const start = getCalendarDateParts(startDate);
  const end = getCalendarDateParts(endDate);
  if (!start || !end) return null;

  const startTime = Date.UTC(start.year, start.month - 1, start.day);
  const endTime = Date.UTC(end.year, end.month - 1, end.day);

  return Math.round((endTime - startTime) / MILLISECONDS_PER_DAY);
};

export const addDaysToDateString = (dateString, days) => {
  const parts = getCalendarDateParts(dateString);
  if (!parts || !Number.isInteger(days)) return '';

  const date = new Date(Date.UTC(parts.year, parts.month - 1, parts.day + days));
  return date.toISOString().slice(0, 10);
};
