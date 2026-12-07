/**
 * Endpoint map for the Reports workspace's layouts (ADR 0114).
 * Mirrors the named routes in routes/reports.php (reports.layouts.*). Layouts are
 * addressed by hashid.
 */
export const reportLayoutRoutes = {
    store: (report: string) => `/reports/${report}/layouts`,
    update: (report: string, layout: string) =>
        `/reports/${report}/layouts/${layout}`,
    destroy: (report: string, layout: string) =>
        `/reports/${report}/layouts/${layout}`,
    default: (report: string) => `/reports/${report}/default-layout`,
} as const;
