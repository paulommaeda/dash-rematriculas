// Compartilhado pelo dashboard e pela Conferência TOTVS.
(() => {
    'use strict';
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));

    // Lista suspensa com caixas de seleção. O <select multiple> original continua guardando o valor
    // (fica oculto) e recebe o evento change, então o restante do painel só lê selectedOptions.
    class MultiSelect {
        constructor(select) {
            this.select = select;
            this.allLabel = select.dataset.all || 'Todos';
            this.root = document.createElement('div');
            this.root.className = 'drj-ms';
            this.root.innerHTML = `<button type="button" class="drj-ms-btn" aria-haspopup="true" aria-expanded="false" aria-label="${escape(select.getAttribute('aria-label') || '')}"><span class="drj-ms-text"></span></button><div class="drj-ms-panel" hidden></div>`;
            this.button = this.root.querySelector('.drj-ms-btn');
            this.panel = this.root.querySelector('.drj-ms-panel');
            select.hidden = true;
            select.after(this.root);
            this.button.addEventListener('click', () => this.toggle());
            this.panel.addEventListener('change', event => {
                const box = event.target;
                if (box.dataset.all !== undefined) [...select.options].forEach(option => { option.selected = false; });
                else select.options[Number(box.dataset.index)].selected = box.checked;
                this.render();
                select.dispatchEvent(new Event('change', {bubbles: true}));
            });
            document.addEventListener('click', event => { if (!this.root.contains(event.target)) this.close(); });
            this.root.addEventListener('keydown', event => {
                if (event.key === 'Escape' && !this.panel.hidden) { event.stopPropagation(); this.close(); this.button.focus(); }
            });
            this.rebuild();
        }

        values() { return [...this.select.selectedOptions].map(option => option.value); }

        set(values) {
            [...this.select.options].forEach(option => { option.selected = values.includes(option.value); });
            this.render();
        }

        // Recria as caixas a partir das opções do select (usado também quando a lista de turmas muda).
        rebuild() {
            this.panel.innerHTML = `<label class="drj-ms-opt drj-ms-all"><input type="checkbox" class="drj-ms-box" data-all> ${escape(this.allLabel)}</label>` + [...this.select.options].map((option, index) => `<label class="drj-ms-opt"><input type="checkbox" class="drj-ms-box" data-index="${index}"> ${escape(option.textContent)}</label>`).join('');
            this.render();
        }

        render() {
            const selected = [...this.select.selectedOptions];
            this.panel.querySelector('[data-all]').checked = !selected.length;
            this.panel.querySelectorAll('[data-index]').forEach(box => { box.checked = this.select.options[Number(box.dataset.index)].selected; });
            const text = !selected.length ? this.allLabel : selected.length === 1 ? selected[0].textContent : `${selected.length} selecionados`;
            this.root.querySelector('.drj-ms-text').textContent = text;
            this.button.title = selected.map(option => option.textContent).join(', ') || this.allLabel;
            this.root.classList.toggle('is-active', selected.length > 0);
        }

        toggle() { this.panel.hidden ? this.open() : this.close(); }
        open() { this.panel.hidden = false; this.button.setAttribute('aria-expanded', 'true'); }
        close() { this.panel.hidden = true; this.button.setAttribute('aria-expanded', 'false'); }
    }

    window.DRJMultiSelect = MultiSelect;
})();
