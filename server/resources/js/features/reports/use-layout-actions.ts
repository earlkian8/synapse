import { router } from '@inertiajs/react';
import { useState } from 'react';
import { normalizeLayout, sameLayout } from './lib';
import { reportLayoutRoutes } from './routes';
import type { ActiveReport, LayoutSettings } from './types';

type Navigate = (params: Record<string, string | number>) => void;

export type LayoutMeta = {
    name: string;
    shared: boolean;
    makeDefault: boolean;
};

/**
 * What the workspace does with layouts (ADR 0114). Trying one out and switching
 * between them are visits to the workspace, so the URL always reopens the view;
 * saving, sharing, removing and choosing a default go to the server, which
 * answers with a toast and sends the workspace back on the right layout with
 * the filters kept.
 */
export function useLayoutActions(active: ActiveReport, navigate: Navigate) {
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    /** The filters and page size the run is on — what a layout change keeps. */
    const base = {
        report: active.key,
        ...active.applied,
        per_page: active.meta.per_page,
        page: 1,
    };

    /** The `layout` query for a saved layout, or for the standard one. */
    const layoutQuery = (id: string | null): Record<string, string> =>
        id
            ? { layout: id }
            : active.default_layout
              ? { layout: 'standard' }
              : {};

    /** Show the run on a layout without keeping it: unchanged from where it started means no `view`. */
    const apply = (settings: LayoutSettings) => {
        const next = normalizeLayout(settings, active.available_columns);
        const unchanged =
            !active.layout.modified &&
            sameLayout(
                next,
                normalizeLayout(
                    active.layout.settings,
                    active.available_columns,
                ),
            );

        if (unchanged) {
            return;
        }

        navigate({
            ...base,
            ...layoutQuery(active.layout.id),
            view: JSON.stringify(next),
        });
    };

    const switchTo = (id: string | null) =>
        navigate({ ...base, ...layoutQuery(id) });

    const discard = () => switchTo(active.layout.id);

    /** Sort the table by a column from its heading: ascending, then descending, then the report's order. */
    const sortBy = (key: string) => {
        const current = active.layout.settings.sort;
        const sort =
            current?.key !== key
                ? { key, direction: 'asc' as const }
                : current.direction === 'asc'
                  ? { key, direction: 'desc' as const }
                  : null;

        navigate({
            ...base,
            ...layoutQuery(active.layout.id),
            view: JSON.stringify({ ...active.layout.settings, sort }),
        });
    };

    const visit = (
        method: 'post' | 'put' | 'delete',
        url: string,
        data: Record<string, unknown>,
        onSuccess?: () => void,
    ) => {
        setProcessing(true);
        setErrors({});

        router.visit(url, {
            method,
            data: data as never,
            preserveScroll: true,
            onError: (bag) => setErrors(bag as Record<string, string>),
            onSuccess: () => onSuccess?.(),
            onFinish: () => setProcessing(false),
        });
    };

    const saveNew = (
        settings: LayoutSettings,
        meta: LayoutMeta,
        onSuccess?: () => void,
    ) =>
        visit(
            'post',
            reportLayoutRoutes.store(active.key),
            {
                name: meta.name.trim(),
                shared: meta.shared,
                make_default: meta.makeDefault,
                settings: normalizeLayout(settings, active.available_columns),
            },
            onSuccess,
        );

    const saveChanges = (settings: LayoutSettings, onSuccess?: () => void) => {
        if (!active.layout.id) {
            return;
        }

        visit(
            'put',
            reportLayoutRoutes.update(active.key, active.layout.id),
            { settings: normalizeLayout(settings, active.available_columns) },
            onSuccess,
        );
    };

    /** Rename the current layout, or change who it is shared with. */
    const updateMeta = (
        meta: Pick<LayoutMeta, 'name' | 'shared'>,
        onSuccess?: () => void,
    ) => {
        if (!active.layout.id) {
            return;
        }

        visit(
            'put',
            reportLayoutRoutes.update(active.key, active.layout.id),
            { name: meta.name.trim(), shared: meta.shared },
            onSuccess,
        );
    };

    const remove = (onSuccess?: () => void) => {
        if (!active.layout.id) {
            return;
        }

        visit(
            'delete',
            reportLayoutRoutes.destroy(active.key, active.layout.id),
            {},
            onSuccess,
        );
    };

    const setDefault = (id: string | null) =>
        visit('put', reportLayoutRoutes.default(active.key), { layout: id });

    return {
        processing,
        errors,
        clearErrors: () => setErrors({}),
        apply,
        switchTo,
        discard,
        sortBy,
        saveNew,
        saveChanges,
        updateMeta,
        remove,
        setDefault,
    };
}

export type LayoutActions = ReturnType<typeof useLayoutActions>;
