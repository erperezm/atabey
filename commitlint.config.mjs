/**
 * Commit message rules: Conventional Commits plus the project's authorship rule.
 *
 * Commits are authored by the repository owner only. A message must not credit a
 * co-author or mention an AI assistant.
 */

/** Trailers and phrases that credit someone else or an assistant. */
const FORBIDDEN_ATTRIBUTION =
  /co-authored-by:|generated (with|by)\b|\bclaude\b|\banthropic\b|\bchatgpt\b|\bcopilot\b|\bopenai\b|\b(ai|llm)[- ](assistant|generated|written)\b/i;

/** @type {import('@commitlint/types').UserConfig} */
export default {
  extends: ['@commitlint/config-conventional'],
  plugins: [
    {
      rules: {
        'no-attribution': (parsed) => {
          const text = parsed.raw ?? '';
          const match = FORBIDDEN_ATTRIBUTION.exec(text);
          return [
            match === null,
            match === null
              ? ''
              : `message must not credit a co-author or mention an AI assistant ("${match[0]}")`,
          ];
        },
      },
    },
  ],
  rules: {
    'no-attribution': [2, 'always'],
    'header-max-length': [2, 'always', 100],
    'body-max-line-length': [0],
    'footer-max-line-length': [0],
  },
};
