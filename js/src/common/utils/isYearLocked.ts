import app from 'flarum/common/app';

export function getLockedYears(): number[] {
  try {
    const raw = app.forum.attribute<string | number[]>('rewindLockedYears') || '[]';
    const parsed = typeof raw === 'string' ? JSON.parse(raw) : raw;
    if (!Array.isArray(parsed)) return [];
    return parsed
      .map((y) => Number(y))
      .filter((y) => Number.isInteger(y) && y >= 2000 && y <= 2100)
      .sort((a, b) => b - a);
  } catch {
    return [];
  }
}

export function isYearLocked(year?: number | string | null): boolean {
  if (!year) return false;
  const parsed = Number(year);
  if (!Number.isInteger(parsed)) return false;
  return getLockedYears().includes(parsed);
}
