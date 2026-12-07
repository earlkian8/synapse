import { useState } from 'react';
import type {
    CsvOptions,
    LayoutSettings,
    LayoutSort,
    PdfOptions,
    ReportColumn,
} from './types';

/**
 * The layout being edited in the layout sheet (ADR 0114): a local copy of the
 * run's layout and the operations on it. Nothing reaches the server until the
 * sheet applies or saves it — and then the server reads it again against the
 * report (LayoutSettings::from), so this only has to be convenient, not trusted.
 */
export function useLayoutDraft(initial: LayoutSettings) {
    const [draft, setDraft] = useState<LayoutSettings>(initial);

    const shownKeys = new Set(draft.columns.map((column) => column.key));

    /** Remove a column; a sort on it goes with it, as on the server. */
    const remove = (key: string) =>
        setDraft((current) => ({
            ...current,
            columns: current.columns.filter((column) => column.key !== key),
            sort: current.sort?.key === key ? null : current.sort,
        }));

    const add = (key: string) =>
        setDraft((current) =>
            current.columns.some((column) => column.key === key)
                ? current
                : {
                      ...current,
                      columns: [...current.columns, { key, label: null }],
                  },
        );

    /** Move the column at `from` to `to`, shifting the ones between. */
    const move = (from: number, to: number) =>
        setDraft((current) => {
            if (to < 0 || to >= current.columns.length || from === to) {
                return current;
            }

            const columns = [...current.columns];
            const [moved] = columns.splice(from, 1);
            columns.splice(to, 0, moved);

            return { ...current, columns };
        });

    const rename = (key: string, label: string) =>
        setDraft((current) => ({
            ...current,
            columns: current.columns.map((column) =>
                column.key === key ? { ...column, label } : column,
            ),
        }));

    const setSort = (sort: LayoutSort | null) =>
        setDraft((current) => ({ ...current, sort }));

    const setTitle = (title: string) =>
        setDraft((current) => ({ ...current, title }));

    const setPdf = <K extends keyof PdfOptions>(key: K, value: PdfOptions[K]) =>
        setDraft((current) => ({
            ...current,
            pdf: { ...current.pdf, [key]: value },
        }));

    const setCsv = <K extends keyof CsvOptions>(key: K, value: CsvOptions[K]) =>
        setDraft((current) => ({
            ...current,
            csv: { ...current.csv, [key]: value },
        }));

    const setAboutSheet = (about_sheet: boolean) =>
        setDraft((current) => ({ ...current, excel: { about_sheet } }));

    /** Back to the columns, order and headings the report was designed with; file options stay. */
    const resetColumns = (standard: LayoutSettings) =>
        setDraft((current) => ({
            ...current,
            columns: standard.columns,
            sort: null,
        }));

    return {
        draft,
        shownKeys,
        remove,
        add,
        move,
        rename,
        setSort,
        setTitle,
        setPdf,
        setCsv,
        setAboutSheet,
        resetColumns,
    };
}

export type LayoutDraft = ReturnType<typeof useLayoutDraft>;

/** A column's definition by key. */
export function columnByKey(
    available: ReportColumn[],
    key: string,
): ReportColumn | undefined {
    return available.find((column) => column.key === key);
}
