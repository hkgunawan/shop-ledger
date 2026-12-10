/*
 * A page left open past the end of the session (a phone left on the counter
 * overnight) gets "419 page expired" on its next click, and Livewire then
 * asks in English whether to reload. Reload straight away instead: the
 * sign-in page then says, in the shop's language, what happened.
 */
const SESSION_ENDED = 'shop-ledger.session-ended';

function reloadWhenThePageExpired(Livewire) {
    Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.status !== 419) {
                return;
            }

            preventDefault();

            // Never reload in a loop: once in half a minute is enough.
            const last = Number(sessionStorage.getItem(SESSION_ENDED) || 0);

            if (Date.now() - last < 30_000) {
                return;
            }

            sessionStorage.setItem(SESSION_ENDED, String(Date.now()));
            window.location.reload();
        });
    });
}

if (window.Livewire) {
    reloadWhenThePageExpired(window.Livewire);
} else {
    document.addEventListener('livewire:init', () => reloadWhenThePageExpired(window.Livewire));
}
