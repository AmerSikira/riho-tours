/**
 * Reserve a tab during the click so slow share preparation cannot lose popup permission.
 */
export async function openPreparedShareWindow(
    prepareUrl: () => Promise<string>,
): Promise<void> {
    const shareWindow = window.open('', '_blank');

    if (!shareWindow) {
        throw new Error(
            'Preglednik je blokirao otvaranje prozora. Dozvolite skočne prozore i pokušajte ponovo.',
        );
    }

    shareWindow.opener = null;

    try {
        const url = await prepareUrl();

        if (!shareWindow.closed) {
            shareWindow.location.replace(url);
        }
    } catch (error) {
        shareWindow.close();

        throw error;
    }
}
