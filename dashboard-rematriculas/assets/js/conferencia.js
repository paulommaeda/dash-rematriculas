(() => {
    'use strict';
    const SITUACOES = {
        divergente: 'Divergente', so_totvs: 'Só no TOTVS', so_dash: 'Só no dash', arquivado: 'Arquivado no dash com contrato',
        duplicado: 'RA repetido no TOTVS', ok: 'Conferido', pendente: 'Pendente no dash, sem contrato',
    };
    const PROBLEMAS = ['divergente', 'so_totvs', 'so_dash', 'arquivado', 'duplicado'];
    const CAMPOS = {status: 'Status', turma: 'Turma', valor_base: 'Valor base', desc_condicional: 'Condicional', desc_incondicional: 'Incondicional total', valor_final: 'Valor final', vencimento: 'Dia do vencimento'};
    const cents = value => Math.round(Number(value) * 100);
    const plain = value => String(value ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase();
    // "6º ANO M", "6 ANO-M" e "6ANOM" são a mesma turma.
    const classKey = value => plain(value).replace(/[^A-Z0-9]/g, '');
    const raKey = value => String(value ?? '').trim();
    const raLoose = value => raKey(value).replace(/^0+(?=.)/, '');

    /** Compara o retorno do RM com os alunos do dashboard. Função pura, sem acesso à página. */
    const compare = (rm, dash) => {
        const exact = new Map(), loose = new Map();
        dash.forEach(student => {
            if (!exact.has(raKey(student.ra))) exact.set(raKey(student.ra), student);
            if (!loose.has(raLoose(student.ra))) loose.set(raLoose(student.ra), student);
        });
        const counts = new Map();
        rm.forEach(item => counts.set(raLoose(item.ra), (counts.get(raLoose(item.ra)) || 0) + 1));
        const matched = new Set();
        const rows = [];
        rm.forEach(item => {
            const student = exact.get(raKey(item.ra)) || loose.get(raLoose(item.ra));
            const row = {ra: item.ra || (student && student.ra) || '', nome: student ? student.nome : item.aluno, turma: student ? student.turma : item.turma, rm: item, dash: student || null, diffs: [], values: {}};
            if (!raKey(item.ra)) {
                row.situacao = 'so_totvs';
                rows.push(row);
                return;
            }
            if (!student) {
                row.situacao = counts.get(raLoose(item.ra)) > 1 ? 'duplicado' : 'so_totvs';
                rows.push(row);
                return;
            }
            matched.add(student);
            const discounts = cents(student.desc_incondicional) + cents(student.desc_indicacao) + cents(student.desc_irmaos);
            const finalValue = cents(student.valor_base) - cents(student.desc_condicional) - discounts;
            const day = item.data_vencimento ? Number(item.data_vencimento.slice(8, 10)) : null;
            const money = (field, dashCents, rmValue) => {
                row.values[field] = {dash: dashCents / 100, rm: rmValue};
                if (rmValue === null || rmValue === undefined || cents(rmValue) !== dashCents) row.diffs.push(field);
            };
            row.values.turma = {dash: student.turma, rm: item.turma};
            if (item.turma && classKey(item.turma) !== classKey(student.turma)) row.diffs.push('turma');
            money('valor_base', cents(student.valor_base), item.valor_integral);
            money('desc_condicional', cents(student.desc_condicional), item.desc_condicional);
            money('desc_incondicional', discounts, item.desc_incondicional);
            money('valor_final', finalValue, item.valor_final);
            row.values.vencimento = {dash: Number(student.vencimento), rm: day};
            if (day !== Number(student.vencimento)) row.diffs.push('vencimento');
            if (!student.novo && !student.status) row.diffs.unshift('status');
            row.situacao = student.arquivado ? 'arquivado' : counts.get(raLoose(item.ra)) > 1 ? 'duplicado' : row.diffs.length ? 'divergente' : 'ok';
            rows.push(row);
        });
        dash.forEach(student => {
            if (matched.has(student) || student.arquivado) return;
            const pending = !student.novo && !student.status;
            rows.push({ra: student.ra, nome: student.nome, turma: student.turma, rm: null, dash: student, diffs: [], values: {}, situacao: pending ? 'pendente' : 'so_dash'});
        });
        const totals = Object.fromEntries(Object.keys(SITUACOES).map(key => [key, 0]));
        rows.forEach(row => totals[row.situacao]++);
        totals.rm = rm.length;
        const rank = row => [...PROBLEMAS, 'ok', 'pendente'].indexOf(row.situacao);
        rows.sort((a, b) => rank(a) - rank(b) || String(a.turma).localeCompare(String(b.turma), 'pt-BR', {numeric: true}) || String(a.nome).localeCompare(String(b.nome), 'pt-BR'));
        return {rows, totals};
    };

    if (typeof module !== 'undefined' && module.exports) module.exports = {compare, SITUACOES, CAMPOS};
    if (typeof window === 'undefined') return;
    window.DRJConferencia = {compare};

    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
    const brl = value => value === null || value === undefined || Number.isNaN(Number(value)) ? '—' : Number(value).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    class Conferencia {
        constructor(root) {
            this.root = root;
            this.result = null;
            this.status = root.querySelector('[data-conf-status]');
            root.querySelector('[data-conf-run]').addEventListener('click', event => this.run(event.currentTarget));
            root.querySelector('[data-conf-export]').addEventListener('click', () => this.export());
            // Campo divergente: lista com caixas de seleção; os campos são fixos, então já entram aqui.
            const fields = root.querySelector('[data-conf-filter="campo"]');
            fields.innerHTML = Object.entries(CAMPOS).map(([key, label]) => `<option value="${key}">${escape(label)}</option>`).join('');
            if (window.DRJMultiSelect) new window.DRJMultiSelect(fields);
            root.querySelectorAll('[data-conf-filter]').forEach(input => {
                input.addEventListener('input', () => { if (this.result) this.render(); });
                input.addEventListener('change', () => { if (this.result) this.render(); });
            });
            root.querySelector('[data-conf-cards]').addEventListener('click', event => {
                const card = event.target.closest('[data-situacao]');
                if (!card) return;
                root.querySelector('[data-conf-filter="situacao"]').value = card.dataset.situacao;
                this.render();
            });
        }

        async run(button) {
            button.disabled = true;
            this.status.className = '';
            this.status.textContent = 'Consultando o TOTVS…';
            try {
                const form = new FormData();
                form.append('action', 'drj_rm_conferencia');
                form.append('nonce', this.root.dataset.nonce);
                const response = await fetch(this.root.dataset.url, {method: 'POST', credentials: 'same-origin', body: form});
                const text = await response.text();
                let data;
                try { data = JSON.parse(text); } catch { throw new Error(this.describe(response.status, text)); }
                if (data === -1 || data === 0) throw new Error('A sessão expirou ou a ação não está disponível. Atualize a página e tente novamente.');
                if (!data.success) throw new Error(data.data?.msg || 'Não foi possível consultar o TOTVS.');
                this.result = compare(data.data.rm, data.data.dash);
                this.fillOptions();
                this.root.querySelector('[data-conf-result]').hidden = false;
                this.root.querySelector('[data-conf-export]').hidden = false;
                this.status.textContent = `Consulta de ${data.data.time}: ${data.data.rm.length} linha(s) do TOTVS.`;
                this.render();
            } catch (error) {
                this.status.className = 'drj-conf-error';
                this.status.textContent = error.message;
            } finally {
                button.disabled = false;
            }
        }

        /** Explica respostas que não são JSON: limite de tempo, erro do PHP ou bloqueio da hospedagem. */
        describe(status, text) {
            const body = String(text || '');
            const detail = body.replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 300);
            let hint = 'O WordPress não devolveu o resultado da consulta.';
            if (/cloudflare/i.test(body) && status >= 500) hint = 'O Cloudflare não recebeu resposta válida do servidor do site enquanto a consulta ao RM rodava. Tente de novo; se repetir, o servidor está encerrando a requisição antes do fim.';
            else if (status === 504 || status === 524 || /maximum execution time|tempo m[aá]ximo/i.test(body)) hint = 'A consulta ao RM passou do tempo limite da hospedagem. Confira se o servidor do RM está acessível pela internet e responde rápido, ou filtre a consulta no RM.';
            else if (/fatal error|erro cr[ií]tico|critical error/i.test(body)) hint = 'O PHP encontrou um erro ao executar a consulta.';
            else if (status === 403 || status === 406) hint = 'A hospedagem ou um firewall bloqueou a requisição.';
            else if (status >= 200 && status < 300 && detail) hint = 'Algum aviso do PHP ou de outro plugin saiu junto com a resposta.';
            return `${hint} (HTTP ${status})${detail ? ' Detalhe: ' + detail : ''}`;
        }

        fillOptions() {
            const classes = [...new Set(this.result.rows.map(row => row.turma).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'pt-BR', {numeric: true}));
            const select = this.root.querySelector('[data-conf-filter="turma"]');
            select.innerHTML = '<option value="">Todas</option>' + classes.map(value => `<option value="${escape(value)}">${escape(value)}</option>`).join('');
        }

        filtered() {
            const filter = Object.fromEntries([...this.root.querySelectorAll('[data-conf-filter]')].map(input => [input.dataset.confFilter, input.multiple ? [...input.selectedOptions].map(option => option.value) : input.value]));
            const search = plain(filter.busca).trim();
            // Vários campos marcados: mostra quem diverge em pelo menos um deles.
            return this.result.rows.filter(row => (filter.situacao === 'problemas' ? PROBLEMAS.includes(row.situacao) : !filter.situacao || row.situacao === filter.situacao)
                && (!filter.campo.length || filter.campo.some(field => row.diffs.includes(field)))
                && (!filter.turma || row.turma === filter.turma)
                && (!search || plain(row.nome).includes(search) || plain(row.ra).includes(search) || plain(row.rm?.aluno).includes(search)));
        }

        cell(row, field, format = brl) {
            const value = row.values[field];
            if (!value) {
                if (row.dash && !row.rm) return format === brl ? this.dashOnly(row, field) : escape(format(Number(row.dash.vencimento)));
                if (row.rm && !row.dash) return `<span class="drj-conf-rm">${escape(this.rmOnly(row, field, format))}</span>`;
                return '—';
            }
            const different = row.diffs.includes(field);
            return `<span>${escape(format(value.dash))}</span>${different ? `<span class="drj-conf-rm" title="Valor no TOTVS">${escape(format(value.rm))}</span>` : ''}`;
        }

        dashOnly(row, field) {
            const s = row.dash;
            const discounts = Number(s.desc_incondicional) + Number(s.desc_indicacao) + Number(s.desc_irmaos);
            return escape(brl({valor_base: s.valor_base, desc_condicional: s.desc_condicional, desc_incondicional: discounts, valor_final: s.valor_base - s.desc_condicional - discounts}[field]));
        }

        rmOnly(row, field, format) {
            const r = row.rm;
            if (field === 'vencimento') return r.data_vencimento ? format(Number(r.data_vencimento.slice(8, 10))) : '—';
            return format({valor_base: r.valor_integral, desc_condicional: r.desc_condicional, desc_incondicional: r.desc_incondicional, valor_final: r.valor_final}[field]);
        }

        render() {
            const totals = this.result.totals;
            const cards = [['rm', 'Linhas no TOTVS', ''], ['ok', 'Conferidos', 'ok'], ['divergente', 'Divergentes', 'divergente'], ['so_totvs', 'Só no TOTVS', 'so_totvs'], ['so_dash', 'Só no dash', 'so_dash'], ['arquivado', 'Arquivados com contrato', 'arquivado'], ['duplicado', 'RA repetido', 'duplicado'], ['pendente', 'Pendentes sem contrato', 'pendente']];
            this.root.querySelector('[data-conf-cards]').innerHTML = cards.filter(([key]) => key === 'rm' || key === 'ok' || totals[key]).map(([key, label, filter]) => `<button type="button" class="drj-conf-card is-${key}" data-situacao="${filter}"><strong>${totals[key]}</strong><span>${label}</span></button>`).join('');
            const rows = this.filtered();
            const day = value => value === null || value === undefined || Number.isNaN(value) ? '—' : String(value).padStart(2, '0');
            this.root.querySelector('[data-conf-rows]').innerHTML = rows.map(row => `<tr class="is-${row.situacao}">
                <td><span class="drj-conf-badge is-${row.situacao}">${escape(SITUACOES[row.situacao])}</span>${row.diffs.length ? `<small>${row.diffs.map(field => escape(CAMPOS[field])).join(', ')}</small>` : ''}</td>
                <td>${escape(row.ra)}</td>
                <td>${escape(row.nome)}${row.rm?.aluno && row.dash && plain(row.rm.aluno) !== plain(row.dash.nome) ? `<small title="Nome no TOTVS">${escape(row.rm.aluno)}</small>` : ''}</td>
                <td>${row.values.turma ? this.cell(row, 'turma', value => value || '—') : escape(row.turma)}</td>
                <td>${this.cell(row, 'valor_base')}</td>
                <td>${this.cell(row, 'desc_condicional')}</td>
                <td>${this.cell(row, 'desc_incondicional')}</td>
                <td>${this.cell(row, 'valor_final')}</td>
                <td>${this.cell(row, 'vencimento', day)}</td>
                <td>${escape(row.rm?.res_financeiro || '')}</td>
                <td>${escape(row.rm?.status || '')}</td>
            </tr>`).join('') || '<tr><td colspan="11">Nenhum registro neste filtro.</td></tr>';
            this.root.querySelector('[data-conf-count]').textContent = `${rows.length} registro(s) exibido(s).`;
        }

        export() {
            if (!this.result || !window.DRJXlsx) return;
            const rows = this.filtered();
            const money = {type: 'money', width: 14};
            const columns = [
                {title: 'Situação', type: 'text', width: 26}, {title: 'Campos divergentes', type: 'text', width: 34},
                {title: 'RA', type: 'text', width: 12}, {title: 'Aluno (dash)', type: 'text', width: 36}, {title: 'Aluno (TOTVS)', type: 'text', width: 36},
                {title: 'Turma (dash)', type: 'text', width: 12}, {title: 'Turma (TOTVS)', type: 'text', width: 12},
                {title: 'V. base (dash)', ...money}, {title: 'V. integral (TOTVS)', ...money},
                {title: 'Cond. (dash)', ...money}, {title: 'Cond. (TOTVS)', ...money},
                {title: 'Incond. total (dash)', ...money}, {title: 'Incond. (TOTVS)', ...money},
                {title: 'Final (dash)', ...money}, {title: 'Final (TOTVS)', ...money},
                {title: 'Venc. dia (dash)', type: 'int', width: 10}, {title: 'Data venc. (TOTVS)', type: 'date', width: 14},
                {title: 'Resp. financeiro', type: 'text', width: 34}, {title: 'Status RM', type: 'text', width: 12}, {title: 'Competência', type: 'text', width: 12},
            ];
            const data = rows.map(row => {
                const s = row.dash, r = row.rm;
                const discounts = s ? Number(s.desc_incondicional) + Number(s.desc_indicacao) + Number(s.desc_irmaos) : null;
                return [
                    SITUACOES[row.situacao], row.diffs.map(field => CAMPOS[field]).join(', '), row.ra, s?.nome || '', r?.aluno || '', s?.turma || '', r?.turma || '',
                    s ? s.valor_base : '', r?.valor_integral ?? '', s ? s.desc_condicional : '', r?.desc_condicional ?? '',
                    s ? Math.round(discounts * 100) / 100 : '', r?.desc_incondicional ?? '', s ? Math.round((s.valor_base - s.desc_condicional - discounts) * 100) / 100 : '', r?.valor_final ?? '',
                    s ? s.vencimento : '', r?.data_vencimento || '', r?.res_financeiro || '', r?.status || '', r?.competencia || '',
                ];
            });
            const today = new Date();
            const stamp = [today.getFullYear(), String(today.getMonth() + 1).padStart(2, '0'), String(today.getDate()).padStart(2, '0')].join('-');
            window.DRJXlsx.download(`conferencia-totvs-${stamp}.xlsx`, window.DRJXlsx.build('Conferência TOTVS', columns, data));
        }
    }

    const start = () => document.querySelectorAll('[data-drj-conferencia]').forEach(root => new Conferencia(root));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
