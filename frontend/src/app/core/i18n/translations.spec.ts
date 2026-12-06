import { TRANSLATIONS } from '../../../testing/transloco-testing';

/** Flattens nested translation objects into dotted keys: `{ a: { b: 'x' } }` -> `['a.b']`. */
function keysOf(node: unknown, prefix = ''): string[] {
  if (typeof node !== 'object' || node === null) {
    return [prefix];
  }
  return Object.entries(node).flatMap(([key, value]) =>
    keysOf(value, prefix ? `${prefix}.${key}` : key),
  );
}

describe('translation files', () => {
  const english = new Set(keysOf(TRANSLATIONS.en));
  const spanish = new Set(keysOf(TRANSLATIONS.es));

  it('define in Spanish every key that exists in English', () => {
    const missing = [...english].filter((key) => !spanish.has(key));
    expect(missing).toEqual([]);
  });

  it('define in English every key that exists in Spanish', () => {
    const extra = [...spanish].filter((key) => !english.has(key));
    expect(extra).toEqual([]);
  });

  it('have no empty values', () => {
    const empty = (Object.keys(TRANSLATIONS) as (keyof typeof TRANSLATIONS)[]).flatMap((lang) =>
      keysOf(TRANSLATIONS[lang]).filter((key) => {
        const value = key
          .split('.')
          .reduce<unknown>(
            (node, part) => (node as Record<string, unknown>)[part],
            TRANSLATIONS[lang],
          );
        return typeof value !== 'string' || value.trim() === '';
      }),
    );
    expect(empty).toEqual([]);
  });
});
