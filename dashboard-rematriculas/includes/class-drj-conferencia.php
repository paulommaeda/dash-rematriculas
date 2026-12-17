<?php
defined('ABSPATH') || exit;

/**
 * Conferência entre o dashboard e uma consulta SQL do TOTVS RM (somente leitura).
 * A consulta é feita sob demanda pela API REST do RM; nada do retorno é gravado no WordPress.
 */
final class DRJ_Conferencia {
    const OPTION = 'drj_rm_settings';
    const PAGE = 'drj-conferencia';
    const MAX_ROWS = 10000;
    const REQUIRED = array('RA', 'VALOR_INTEGRAL', 'DESCONTO_CONDICIONAL', 'DESCONTO_INCONDICIONAL', 'VALOR_FINAL', 'DATAVENCIMENTO');
    const OPTIONAL = array('ALUNO', 'TURMA', 'CURSO', 'RES_FINANCEIRO', 'STATUS', 'PARCELA', 'COMPETENCIA');

    public static function register() {
        add_action('admin_menu', array(__CLASS__, 'menu'), 20);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_drj_save_rm', array(__CLASS__, 'handle_save'));
        add_action('wp_ajax_drj_rm_conferencia', array(__CLASS__, 'ajax_compare'));
    }

    public static function menu() {
        add_submenu_page('dashboard-rematriculas', 'Conferência TOTVS', 'Conferência TOTVS', 'manage_options', self::PAGE, array(__CLASS__, 'admin'));
    }

    public static function assets($hook) {
        if (strpos((string) $hook, self::PAGE) === false) return;
        wp_enqueue_style('drj-conferencia', DRJ_URL . 'assets/css/conferencia.css', array(), DRJ_VERSION);
        wp_enqueue_style('drj-multiselect', DRJ_URL . 'assets/css/multiselect.css', array('drj-conferencia'), DRJ_VERSION);
        wp_enqueue_script('drj-xlsx', DRJ_URL . 'assets/js/xlsx-writer.js', array(), DRJ_VERSION, true);
        wp_enqueue_script('drj-multiselect', DRJ_URL . 'assets/js/multiselect.js', array(), DRJ_VERSION, true);
        wp_enqueue_script('drj-conferencia', DRJ_URL . 'assets/js/conferencia.js', array('drj-xlsx', 'drj-multiselect'), DRJ_VERSION, true);
    }

    public static function settings() {
        return array_merge(array('url' => '', 'username' => '', 'password' => '', 'sentenca' => '', 'coligada' => '1', 'sistema' => 'S', 'parametros' => ''), (array) get_option(self::OPTION, array()));
    }

    private static function key() {
        return hash('sha256', wp_salt('secure_auth') . '|drj-rm', true);
    }

    /** A senha precisa ser recuperável para Basic Auth; só é armazenada cifrada. */
    private static function encrypt($password) {
        if (!function_exists('openssl_encrypt')) return new WP_Error('drj_cifra_indisponivel', 'A integração exige a extensão OpenSSL do PHP.');
        $iv = random_bytes(12);
        $tag = '';
        $data = openssl_encrypt($password, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($data === false) return new WP_Error('drj_cifra_indisponivel', 'Não foi possível proteger a senha.');
        return base64_encode($iv) . '.' . base64_encode($tag) . '.' . base64_encode($data);
    }

    private static function decrypt($value) {
        if (!function_exists('openssl_decrypt') || !is_string($value)) return false;
        $parts = explode('.', $value);
        if (count($parts) !== 3) return false;
        $iv = base64_decode($parts[0], true);
        $tag = base64_decode($parts[1], true);
        $data = base64_decode($parts[2], true);
        if ($iv === false || strlen($iv) !== 12 || $tag === false || strlen($tag) !== 16 || $data === false) return false;
        return openssl_decrypt($data, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
    }

    public static function save($input) {
        if (!current_user_can('manage_options')) return new WP_Error('drj_sem_permissao', 'Somente administradores podem configurar a conferência.');
        if (!is_array($input)) return new WP_Error('drj_config_invalida', 'Configuração inválida.');
        $config = self::settings();
        $next = array();
        foreach (array('url', 'username', 'password', 'sentenca', 'coligada', 'sistema', 'parametros') as $key) {
            if (isset($input[$key]) && !is_string($input[$key])) return new WP_Error('drj_config_invalida', 'Preencha os campos com texto.');
            $next[$key] = trim($input[$key] ?? '');
        }
        if ($next['url'] !== '') {
            $url = wp_parse_url($next['url']);
            if (!$url || strtolower($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
                return new WP_Error('drj_config_invalida', 'Informe o endereço HTTPS do servidor do RM, por exemplo https://rm.suaescola.com.br:8051, sem usuário ou senha.');
            }
            // Aceita o endereço base ou qualquer URL colada (SOAP, REST, ?wsdl): guarda só servidor e porta.
            $next['url'] = self::origin($next['url']);
        }
        $config['url'] = self::origin($config['url']);
        if ($next['sentenca'] !== '' && !preg_match('/^[A-Za-z0-9._-]{1,40}$/D', $next['sentenca'])) return new WP_Error('drj_config_invalida', 'Informe o código da consulta SQL (CODSENTENCA), sem espaços.');
        if (!preg_match('/^[0-9]{1,5}$/D', $next['coligada'])) return new WP_Error('drj_config_invalida', 'Informe a coligada da consulta (use 0 para consulta global).');
        if (!preg_match('/^[A-Za-z0-9]{1,2}$/D', $next['sistema'])) return new WP_Error('drj_config_invalida', 'Informe o código do sistema da consulta (Educacional = S).');
        $next['sistema'] = strtoupper($next['sistema']);
        if (strlen($next['parametros']) > 500 || preg_match('/[\x00-\x1f\x7f]/', $next['parametros'])) return new WP_Error('drj_config_invalida', 'Parâmetros inválidos. Use NOME=valor;OUTRO=valor.');
        if ($next['parametros'] !== '') {
            foreach (explode(';', $next['parametros']) as $pair) {
                if (!preg_match('/^[A-Za-z0-9_]+=.*$/D', trim($pair))) return new WP_Error('drj_config_invalida', 'Use os parâmetros no formato NOME=valor;OUTRO=valor.');
            }
        }
        if (strlen($next['username']) > 190 || preg_match('/[:\x00-\x1f\x7f]/', $next['username'])) return new WP_Error('drj_config_invalida', 'Usuário do RM inválido.');
        if (!empty($input['clear_password'])) {
            $next['password'] = '';
        } elseif ($next['password'] === '') {
            // Um novo servidor ou usuário exige nova senha, evitando repassar a anterior.
            $next['password'] = ($next['url'] === $config['url'] && $next['username'] === $config['username']) ? $config['password'] : '';
        } else {
            if (strlen($next['password']) > 512 || preg_match('/[\x00-\x1f\x7f]/', $next['password'])) return new WP_Error('drj_config_invalida', 'Senha inválida.');
            $encrypted = self::encrypt($next['password']);
            if (is_wp_error($encrypted)) return $encrypted;
            $next['password'] = $encrypted;
        }
        if ($next !== $config && !update_option(self::OPTION, $next, false) && get_option(self::OPTION) !== $next) {
            return new WP_Error('drj_falha_configuracao', 'Não foi possível salvar a configuração.');
        }
        return true;
    }

    public static function handle_save() {
        if (!current_user_can('manage_options')) wp_die('Acesso restrito.', '', array('response' => 403));
        check_admin_referer('drj_save_rm');
        $input = isset($_POST['drj_rm']) && is_array($_POST['drj_rm']) ? wp_unslash($_POST['drj_rm']) : array();
        $result = self::save($input);
        if (is_wp_error($result)) set_transient('drj_rm_error_' . get_current_user_id(), $result->get_error_message(), 60);
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . '&drj_rm_saved=' . (is_wp_error($result) ? '0' : '1')));
        exit;
    }

    public static function admin() {
        if (!current_user_can('manage_options')) return;
        $rm = self::settings();
        $rm_error = get_transient('drj_rm_error_' . get_current_user_id());
        delete_transient('drj_rm_error_' . get_current_user_id());
        $configured = $rm['url'] !== '' && $rm['username'] !== '' && $rm['password'] !== '' && $rm['sentenca'] !== '';
        include DRJ_PATH . 'templates/conferencia.php';
    }

    /** "https://host:porta/qualquer/caminho?x" → "https://host:porta". */
    public static function origin($url) {
        $parts = wp_parse_url((string) $url);
        if (!$parts || empty($parts['host'])) return '';
        return 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    public static function endpoint($settings) {
        $url = self::origin($settings['url']) . '/api/framework/v1/consultaSQLServer/RealizaConsulta/' . rawurlencode($settings['sentenca']) . '/' . rawurlencode($settings['coligada']) . '/' . rawurlencode($settings['sistema']);
        return $settings['parametros'] !== '' ? $url . '?parameters=' . rawurlencode($settings['parametros']) : $url;
    }

    /** Converte "1.523,00", "1523,0000", "1523.0000" ou números em float. */
    public static function number($value) {
        if (is_int($value) || is_float($value)) return (float) $value;
        if (!is_string($value)) return null;
        $text = trim(str_replace(array('R$', ' '), '', $value));
        if ($text === '') return 0.0;
        if (strpos($text, ',') !== false) $text = str_replace(array('.', ','), array('', '.'), $text);
        return is_numeric($text) ? (float) $text : null;
    }

    /** Aceita "2027-01-30T00:00:00", "2027-01-30" ou "30/01/2027". Retorna AAAA-MM-DD. */
    public static function date($value) {
        if (!is_string($value)) return '';
        $text = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) return "$m[1]-$m[2]-$m[3]";
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $text, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) return "$m[3]-$m[2]-$m[1]";
        return '';
    }

    private static function text($value) {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** Valida e reduz o retorno do RM às colunas usadas na conferência. */
    public static function normalize_rows($rows) {
        if (!is_array($rows) || ($rows && array_keys($rows) !== range(0, count($rows) - 1))) {
            return new WP_Error('drj_rm_formato', 'O RM não retornou uma lista de registros. Confira o código da consulta, a coligada e o sistema.');
        }
        if (count($rows) > self::MAX_ROWS) return new WP_Error('drj_rm_volume', 'A consulta retornou mais de ' . self::MAX_ROWS . ' linhas. Filtre a consulta no RM.');
        $result = array();
        foreach ($rows as $index => $row) {
            if (!is_array($row)) return new WP_Error('drj_rm_formato', 'O retorno do RM contém registros inválidos.');
            $row = array_change_key_case($row, CASE_UPPER);
            if ($index === 0) {
                $missing = array_diff(self::REQUIRED, array_keys($row));
                if ($missing) {
                    $found = implode(', ', array_slice(array_map('sanitize_text_field', array_keys($row)), 0, 30));
                    return new WP_Error('drj_rm_colunas', 'A consulta não tem as colunas obrigatórias: ' . implode(', ', $missing) . '. Colunas recebidas: ' . $found . '.');
                }
            }
            $item = array('ra' => self::text($row['RA'] ?? ''));
            foreach (array('VALOR_INTEGRAL' => 'valor_integral', 'DESCONTO_CONDICIONAL' => 'desc_condicional', 'DESCONTO_INCONDICIONAL' => 'desc_incondicional', 'VALOR_FINAL' => 'valor_final') as $column => $key) {
                $item[$key] = self::number($row[$column] ?? null);
            }
            $item['data_vencimento'] = self::date($row['DATAVENCIMENTO'] ?? '');
            foreach (self::OPTIONAL as $column) {
                $item[strtolower($column)] = self::text($row[$column] ?? '');
            }
            $result[] = $item;
        }
        return $result;
    }

    public static function fetch() {
        $settings = self::settings();
        $password = self::decrypt($settings['password']);
        if (!$settings['url'] || !$settings['username'] || !$settings['sentenca'] || !$password) {
            return new WP_Error('drj_rm_nao_configurado', 'Configure o endereço do RM, o usuário, a senha e o código da consulta. Se as chaves do WordPress mudaram, informe a senha novamente.');
        }
        // wp_remote_get permite portas próprias do RM (ex.: 8051). O endereço é definido só por administradores e exige HTTPS.
        // Fica abaixo do limite comum de 30 s do PHP, para devolver um erro legível em vez de uma página de erro.
        $response = wp_remote_get(self::endpoint($settings), array(
            'timeout' => 20, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 16 * 1024 * 1024,
            'headers' => array('Accept' => 'application/json', 'Authorization' => 'Basic ' . base64_encode($settings['username'] . ':' . $password)),
        ));
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
            if (stripos($message, 'timed out') !== false || stripos($message, 'cURL error 28') !== false) {
                return new WP_Error('drj_rm_tempo', 'O RM não respondeu em 20 segundos. Confira se o endereço e a porta estão acessíveis pela internet (a hospedagem precisa alcançar o RM) e se a consulta é rápida. Detalhe: ' . $message);
            }
            return new WP_Error('drj_rm_conexao', 'Não foi possível conectar ao RM: ' . $message . ' Verifique o endereço, a porta, o certificado HTTPS e se o servidor do RM aceita conexões da hospedagem.');
        }
        $http = (int) wp_remote_retrieve_response_code($response);
        if ($http === 401 || $http === 403) return new WP_Error('drj_rm_acesso', 'O RM recusou o acesso (HTTP ' . $http . '). Confira usuário, senha e a permissão do usuário para executar a consulta.');
        if ($http === 404) return new WP_Error('drj_rm_endereco', 'O RM respondeu HTTP 404. Confira o endereço do servidor e se a API REST do RM está habilitada.');
        if ($http !== 200) return new WP_Error('drj_rm_http', 'O RM respondeu HTTP ' . $http . '. Confira o código da consulta, a coligada, o sistema e os parâmetros.' . self::rm_message(wp_remote_retrieve_body($response)));
        $body = json_decode(wp_remote_retrieve_body($response), true, 64, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE) return new WP_Error('drj_rm_json', 'A resposta do RM não está em JSON. Confira se o endereço aponta para a API REST do RM.');
        return self::normalize_rows($body);
    }

    /** Trecho legível da mensagem de erro devolvida pelo RM (JSON ou texto), sem marcação. */
    public static function rm_message($body) {
        $body = (string) $body;
        $data = json_decode($body, true);
        if (is_array($data)) {
            foreach (array('message', 'Message', 'detailedMessage', 'DetailedMessage', 'error', 'ExceptionMessage') as $key) {
                if (isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '') { $body = $data[$key]; break; }
            }
        }
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($body)));
        if ($text === '') return '';
        return ' Mensagem do RM: ' . (function_exists('mb_substr') ? mb_substr($text, 0, 300) : substr($text, 0, 300));
    }

    /** Dados do dashboard no formato usado pela comparação. */
    public static function dashboard_rows() {
        $rows = array();
        foreach (DRJ_Students::all('todos') as $student) {
            $financial = DRJ_Pricing::financial($student);
            $rows[] = array(
                'id' => (int) $student->id,
                'ra' => (string) $student->ra,
                'nome' => (string) $student->nome_aluno,
                'turma' => (string) $student->turma,
                'novo' => $student->tipo_aluno === 'novo' || ($student->tipo_aluno === '' && strpos((string) $student->ra, 'NOV-') === 0),
                'status' => (int) $student->status_rematricula,
                'arquivado' => (int) $student->arquivado,
                'valor_base' => $financial['valor_2027'],
                'desc_condicional' => $financial['desc_condicional'],
                'desc_incondicional' => $financial['desc_incondicional'],
                'desc_indicacao' => $financial['desc_indicacao'],
                'desc_irmaos' => $financial['desc_irmaos'],
                'vencimento' => (int) ($student->vencimento ?: 5),
                'parcelas' => (int) ($student->parcelas ?: 12),
            );
        }
        return $rows;
    }

    public static function ajax_compare() {
        if (!current_user_can('manage_options')) wp_send_json_error(array('msg' => 'Acesso restrito a administradores.'), 403);
        check_ajax_referer('drj_rm_conferencia', 'nonce');
        // Erros vão com HTTP 200 e success=false: proxies como o Cloudflare substituem
        // respostas 5xx pela própria página e escondem a mensagem do plugin.
        if (!DRJ_Database::ready()) wp_send_json_error(array('msg' => 'Atualize o banco do painel antes de conferir.'));
        if (function_exists('set_time_limit')) @set_time_limit(60);
        // Avisos do PHP ou de outros plugins não podem corromper o JSON da resposta.
        ob_start();
        $error = null;
        $payload = null;
        try {
            $rm = self::fetch();
            if (is_wp_error($rm)) {
                $error = array($rm->get_error_message());
            } else {
                $payload = array('rm' => $rm, 'dash' => self::dashboard_rows(), 'time' => wp_date('d/m/Y H:i:s'));
            }
        } catch (Throwable $exception) {
            $error = array('Não foi possível concluir a conferência: ' . $exception->getMessage());
        }
        if (ob_get_level() > 0) ob_end_clean();
        if ($error) wp_send_json_error(array('msg' => $error[0]));
        wp_send_json_success($payload);
    }
}
