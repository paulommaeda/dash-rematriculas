<?php defined('ABSPATH') || exit; ?>
<div class="wrap drj-conf" data-drj-conferencia data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('drj_rm_conferencia')); ?>">
    <h1>Conferência TOTVS RM</h1>
    <p>Compara os valores do dashboard com a sua consulta SQL do RM, aluno por aluno, pelo RA. A consulta é feita na hora e é somente leitura: nada é alterado no RM nem no dashboard, e o retorno do RM não é gravado no WordPress.</p>
    <?php if ($rm_error) : ?><div class="notice notice-error inline"><p><?php echo esc_html($rm_error); ?></p></div><?php endif; ?>
    <?php if (isset($_GET['drj_rm_saved']) && $_GET['drj_rm_saved'] === '1') : ?><div class="notice notice-success inline"><p>Configuração salva.</p></div><?php endif; ?>

    <details class="drj-conf-settings" <?php echo $configured ? '' : 'open'; ?>>
        <summary>Configuração da consulta no RM</summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="drj_save_rm">
            <?php wp_nonce_field('drj_save_rm'); ?>
            <label>Endereço do servidor do RM<input type="url" name="drj_rm[url]" value="<?php echo esc_attr($rm['url']); ?>" placeholder="https://rm.suaescola.com.br:8051" required></label>
            <p class="description">Endereço HTTPS da API REST do RM (host e porta). O plugin chama <code>/api/framework/v1/consultaSQLServer/RealizaConsulta</code>.</p>
            <div class="drj-conf-grid">
                <label>Código da consulta (CODSENTENCA)<input type="text" name="drj_rm[sentenca]" value="<?php echo esc_attr($rm['sentenca']); ?>" placeholder="Ex.: CONF.REMAT" required></label>
                <label>Coligada da consulta<input type="text" name="drj_rm[coligada]" inputmode="numeric" value="<?php echo esc_attr($rm['coligada']); ?>" required></label>
                <label>Sistema<input type="text" name="drj_rm[sistema]" value="<?php echo esc_attr($rm['sistema']); ?>" maxlength="2" required></label>
            </div>
            <label>Parâmetros da consulta (opcional)<input type="text" name="drj_rm[parametros]" value="<?php echo esc_attr($rm['parametros']); ?>" placeholder="Ex.: CODCOLIGADA_N=1;CODPERLET_S=2027"></label>
            <p class="description">Use o formato <code>NOME=valor;OUTRO=valor</code>, com os nomes dos parâmetros da consulta no RM.</p>
            <div class="drj-conf-grid">
                <label>Usuário do RM<input type="text" name="drj_rm[username]" value="<?php echo esc_attr($rm['username']); ?>" autocomplete="off" required></label>
                <label>Nova senha<input type="password" name="drj_rm[password]" value="" autocomplete="new-password"></label>
            </div>
            <p class="description"><?php echo $rm['password'] !== '' ? 'Há uma senha cadastrada, armazenada cifrada. Deixe vazio para mantê-la.' : 'Nenhuma senha cadastrada.'; ?> Alterar o endereço ou o usuário exige informar a senha de novo. Use um usuário do RM com permissão apenas para executar esta consulta.</p>
            <label class="drj-conf-inline"><input type="checkbox" name="drj_rm[clear_password]" value="1"> Remover a senha armazenada</label>
            <p class="description">Colunas obrigatórias na consulta: <code><?php echo esc_html(implode(', ', DRJ_Conferencia::REQUIRED)); ?></code>. Opcionais exibidas na tela: <code>ALUNO, TURMA, RES_FINANCEIRO, STATUS, COMPETENCIA</code>.</p>
            <p><button class="button button-primary" type="submit">Salvar configuração</button></p>
        </form>
    </details>

    <div class="drj-conf-actions">
        <button type="button" class="button button-primary button-hero" data-conf-run <?php disabled(!$configured); ?>>Consultar TOTVS e conferir</button>
        <button type="button" class="button button-hero" data-conf-export hidden>📥 Exportar .xlsx</button>
        <span data-conf-status role="status" aria-live="polite"></span>
    </div>

    <div data-conf-result hidden>
        <div class="drj-conf-cards" data-conf-cards></div>
        <div class="drj-conf-filters">
            <label>Situação<select data-conf-filter="situacao">
                <option value="problemas">Somente com problema</option>
                <option value="">Todas</option>
                <option value="divergente">Divergente</option>
                <option value="so_totvs">Só no TOTVS</option>
                <option value="so_dash">Só no dash</option>
                <option value="arquivado">Arquivado no dash com contrato</option>
                <option value="duplicado">RA repetido no TOTVS</option>
                <option value="ok">Conferido</option>
                <option value="pendente">Pendente no dash, sem contrato</option>
            </select></label>
            <div class="drj-conf-field"><span>Campo divergente</span><select multiple data-conf-filter="campo" data-all="Qualquer" aria-label="Campo divergente"></select></div>
            <label>Turma<select data-conf-filter="turma"><option value="">Todas</option></select></label>
            <label>Busca<input type="search" data-conf-filter="busca" placeholder="RA ou nome"></label>
        </div>
        <p class="drj-conf-help">Em cada célula, o valor de cima é o do dash e, quando diferente, o valor do TOTVS aparece em vermelho embaixo. “Incond. total” no dash é a soma de incondicional + indicação + irmãos. “Venc.” compara o dia da DATAVENCIMENTO.</p>
        <div class="drj-conf-table-wrap">
            <table class="widefat striped drj-conf-table">
                <thead><tr><th>Situação</th><th>RA</th><th>Aluno</th><th>Turma</th><th>V. base</th><th>Cond.</th><th>Incond. total</th><th>Final</th><th>Venc.</th><th>Resp. financeiro</th><th>Status RM</th></tr></thead>
                <tbody data-conf-rows></tbody>
            </table>
        </div>
        <p data-conf-count></p>
    </div>
</div>
