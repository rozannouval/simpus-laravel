import { useCallback } from 'react';

export type GetInitialsFn = (fullName: string) => string;

const ACADEMIC_PREFIXES = new Set([
    'dr',
    'drs',
    'dra',
    'prof',
    'ir',
    'h',
    'hj',
    'kh',
]);

function cleanToken(token: string): string {
    return token.replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, '');
}

function getInitial(word: string): string {
    return Array.from(word)[0] ?? '';
}

export function useInitials(): GetInitialsFn {
    return useCallback((fullName: string): string => {
        const withoutParens = fullName.replace(/\([^)]*\)/gu, ' ');
        const withoutDegreeSuffix =
            withoutParens.split(',')[0] ?? withoutParens;

        const rawTokens = withoutDegreeSuffix
            .trim()
            .split(/\s+/u)
            .map(cleanToken)
            .filter(Boolean);

        let tokens = rawTokens;
        if (tokens.length >= 3) {
            const stripped = tokens.filter(
                (t) => !ACADEMIC_PREFIXES.has(t.toLowerCase()),
            );
            if (stripped.length > 0) {
                tokens = stripped;
            }
        }

        if (tokens.length === 0) {
            return '';
        }

        if (tokens.length === 1) {
            return getInitial(tokens[0]).toUpperCase();
        }

        const firstInitial = getInitial(tokens[0]);
        const lastInitial = getInitial(tokens[tokens.length - 1]);

        return `${firstInitial}${lastInitial}`.toUpperCase();
    }, []);
}
