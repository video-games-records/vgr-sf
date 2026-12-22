import { Controller } from '@hotwired/stimulus';

/*
 * One Twitch player for every live stream: clicking a stream card loads it in the player
 * without reloading the page (the card still links to ?channel=<login> without JS).
 */
export default class extends Controller {
    static targets = ['frame', 'name', 'game', 'title', 'viewers', 'profile', 'channel'];

    select(event) {
        event.preventDefault();
        // Raw strings from the data attributes: event.params would JSON-cast them
        // (a login "1e10" would become a number, a title "null" would vanish).
        const data = event.currentTarget.dataset;
        const login = data.twitchPlayerLoginParam ?? '';
        const name = data.twitchPlayerNameParam ?? '';
        const game = data.twitchPlayerGameParam ?? '';
        const title = data.twitchPlayerTitleParam ?? '';
        const viewers = data.twitchPlayerViewersParam ?? '';
        const profile = data.twitchPlayerProfileParam ?? '';

        const url = new URL('https://player.twitch.tv/');
        url.searchParams.set('channel', login);
        url.searchParams.set('parent', window.location.hostname);
        url.searchParams.set('muted', 'true');
        this.frameTarget.src = url.toString();
        this.frameTarget.title = name;

        this.nameTarget.textContent = name;
        this.gameTarget.textContent = game;
        this.titleTarget.textContent = title;
        this.viewersTarget.textContent = viewers;
        this.profileTarget.href = profile || '#';
        this.profileTarget.classList.toggle('d-none', !profile);
        this.channelTarget.href = `https://www.twitch.tv/${encodeURIComponent(login)}`;

        this.frameTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}
