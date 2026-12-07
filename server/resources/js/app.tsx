import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'SYNAPSE';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // The workspace picker is pre-workspace chrome — it brings its own
            // full-screen layout rather than the app shell.
            case name === 'workspaces':
                return null;
            case name.startsWith('careers/'):
                return null;
            // The invitation landing page is answered by people with no account
            // anywhere yet (ADR 0026) — it cannot assume the app shell.
            case name === 'invite':
                return null;
            // A kiosk is a device at a site, not a page of the app (ADR 0092):
            // nobody is signed in on it, and it brings its own screen.
            case name === 'kiosk':
                return null;
            // A QR station's screen (ADR 0103) is a device on a wall too: the
            // code and the time, nothing to click into the app from.
            case name === 'attendance/qr-display':
                return null;
            // Scanning a QR station with a phone's own camera (ADR 0103): a
            // page for somebody who is not signed in, on their phone.
            case name === 'qr-scan':
                return null;
            // The Privacy Policy and the Terms of Service are public, and read
            // before anybody has an account (ADR 0063).
            case name.startsWith('legal/'):
                return null;
            // Checking a certificate (ADR 0111) is for whoever was handed one,
            // who has no account here.
            case name === 'verify-certificate':
                return null;
            // Company setup is pre-dashboard chrome: a brand-new company has
            // nothing for the sidebar to link to yet, and the wizard carries its
            // own rail. See RequireCompanySetup.
            case name === 'setup/wizard':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
