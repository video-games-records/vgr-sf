import { Controller } from '@hotwired/stimulus';
import Sortable from 'sortablejs';

/**
 * Sorts the player's consoles by drag and drop, saving the order after each move.
 *
 * Usage:
 *   <div data-controller="console-sort" data-console-sort-url-value="..." data-console-sort-token-value="...">
 *       <div data-console-sort-target="error" class="d-none">...</div>
 *       <div data-console-sort-target="list">
 *           <div data-console-id="1"><i class="console-handle"></i></div>
 *       </div>
 *   </div>
 */
export default class extends Controller {
    static targets = ['list', 'error'];
    static values = { url: String, token: String };

    connect() {
        this.sortable = new Sortable(this.listTarget, {
            animation: 150,
            dataIdAttr: 'data-console-id',
            ghostClass: 'opacity-50',
            // A handle keeps the page scrollable on touch screens
            handle: '.console-handle',
            onEnd: () => this.save(),
        });
        this.savedOrder = this.sortable.toArray();
    }

    disconnect() {
        this.sortable?.destroy();
        this.sortable = null;
    }

    async save() {
        const sortable = this.sortable;
        const order = sortable.toArray();
        if (order.join() === this.savedOrder.join()) {
            return;
        }

        // No other move until the response, so that two saves cannot cross
        sortable.option('disabled', true);
        const saved = await this.send(order);

        if (this.sortable !== sortable) {
            return; // the page was left in the meantime
        }

        if (saved) {
            this.savedOrder = order;
        } else {
            sortable.sort(this.savedOrder, true);
        }
        this.errorTarget.classList.toggle('d-none', saved);
        sortable.option('disabled', false);
    }

    async send(order) {
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': this.tokenValue,
                },
                body: JSON.stringify({ ids: order.map(Number) }),
            });

            // Not response.ok: an expired session redirects to the login page, which answers 200
            return response.status === 204;
        } catch {
            return false;
        }
    }
}
