type NavigatorWithStandalone = Navigator & { standalone?: boolean };

export const standaloneDisplayQuery = '(display-mode: standalone)';

export function isNavigatorStandalone(): boolean {
    return (navigator as NavigatorWithStandalone).standalone === true;
}

export function isStandaloneDisplay(): boolean {
    return (
        window.matchMedia(standaloneDisplayQuery).matches ||
        isNavigatorStandalone()
    );
}
