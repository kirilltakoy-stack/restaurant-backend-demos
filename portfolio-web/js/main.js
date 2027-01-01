import {startBooking} from './booking.js';
import {startEvents} from './events.js';
import {$} from './page.js';
import {startSearch} from './search.js';

const tabs = [...document.querySelectorAll('.switcher a')];

function chooseDemo() {
    const current = tabs.find(tab => tab.hash === location.hash);
    if (!current) return;
    for (const tab of tabs) {
        const active = tab === current;
        $(tab.hash + '-panel').hidden = !active;
        if (active) tab.setAttribute('aria-current', 'true');
        else tab.removeAttribute('aria-current');
    }
    $('.switcher').scrollIntoView();
}

window.addEventListener('hashchange', chooseDemo);
tabs.forEach(tab => tab.addEventListener('click', () => {
    if (tab.hash === location.hash) chooseDemo();
}));

chooseDemo();
startBooking();
startSearch();
startEvents();
