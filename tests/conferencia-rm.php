<?php
/** php tests/conferencia-rm.php; sem WordPress: simula as funções usadas e o retorno da API do RM. */
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

class WP_Error {
    private $code, $message;
    public function __construct($code = '', $message = '') { $this->code = $code; $this->message = $message; }
    public function get_error_message() { return $this->message; }
    public function get_error_code() { return $this->code; }
}
$GLOBALS['drj_options'] = array();
$GLOBALS['drj_http'] = null;
function is_wp_error($value) { return $value instanceof WP_Error; }
function add_action() {}
function current_user_can() { return true; }
function get_option($key, $default = false) { return $GLOBALS['drj_options'][$key] ?? $default; }
function update_option($key, $value) { $GLOBALS['drj_options'][$key] = $value; return true; }
function wp_salt() { return 'sal-de-teste'; }
function wp_parse_url($url) { return parse_url($url); }
function esc_url_raw($url) { return $url; }
function untrailingslashit($value) { return rtrim($value, '/\\'); }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function wp_remote_get($url, $args) { $GLOBALS['drj_request'] = array($url, $args); return $GLOBALS['drj_http']; }
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
require __DIR__ . '/../dashboard-rematriculas/includes/class-drj-conferencia.php';

$total = 0;
function check($valid, $label) {
    global $total;
    if (!$valid) { fwrite(STDERR, 'FALHOU: ' . $label . PHP_EOL); exit(1); }
    $total++;
    echo 'OK ' . $label . PHP_EOL;
}

check(DRJ_Conferencia::number('1523,0000') === 1523.0 && DRJ_Conferencia::number('1.523,50') === 1523.5 && DRJ_Conferencia::number(103) === 103.0 && DRJ_Conferencia::number('103.0000') === 103.0, 'valores do RM em texto ou número');
check(DRJ_Conferencia::number('abc') === null && DRJ_Conferencia::number(null) === null, 'valor inválido vira vazio');
check(DRJ_Conferencia::date('2027-01-30T00:00:00') === '2027-01-30' && DRJ_Conferencia::date('05/01/2027') === '2027-01-05' && DRJ_Conferencia::date('31/02/2027') === '', 'datas ISO e dd/mm/aaaa');

$rows = DRJ_Conferencia::normalize_rows(array(
    array('RA' => '203279', 'ALUNO' => 'GIOVANNA GUIGUER ARNDT', 'TURMA' => '2SERIEBM', 'CURSO' => 'ENSMEDIO', 'RES_FINANCEIRO' => 'BRUNO GUIGUER COSTA', 'VALOR_INTEGRAL' => 1523.0, 'DESCONTO_CONDICIONAL' => 103.0, 'DESCONTO_INCONDICIONAL' => 0, 'VALOR_FINAL' => 1420.0, 'DATAVENCIMENTO' => '2027-01-30T00:00:00', 'PARCELA' => 1, 'STATUS' => 'A Vencer', 'COMPETENCIA' => '01/2027'),
    array('ra' => '300022', 'aluno' => 'AMANDA VIVANCO', 'valor_integral' => '1293,0000', 'desconto_condicional' => '103,0000', 'desconto_incondicional' => '100,0000', 'valor_final' => '1090,0000', 'datavencimento' => '05/01/2027'),
));
check(is_array($rows) && count($rows) === 2, 'retorno do RM normalizado');
check($rows[0]['ra'] === '203279' && $rows[0]['valor_integral'] === 1523.0 && $rows[0]['data_vencimento'] === '2027-01-30' && $rows[0]['res_financeiro'] === 'BRUNO GUIGUER COSTA', 'colunas do print lidas corretamente');
check($rows[1]['desc_incondicional'] === 100.0 && $rows[1]['data_vencimento'] === '2027-01-05' && $rows[1]['turma'] === '', 'nomes de coluna em minúsculas e colunas opcionais ausentes');
$missing = DRJ_Conferencia::normalize_rows(array(array('RA' => '1', 'VALOR' => 10)));
check(is_wp_error($missing) && strpos($missing->get_error_message(), 'VALOR_INTEGRAL') !== false && strpos($missing->get_error_message(), 'Colunas recebidas: RA, VALOR') !== false, 'coluna obrigatória ausente explica o que faltou');
check(is_wp_error(DRJ_Conferencia::normalize_rows(array('erro' => 'x'))), 'objeto em vez de lista é recusado');
check(DRJ_Conferencia::normalize_rows(array()) === array(), 'consulta vazia é aceita');

check(is_wp_error(DRJ_Conferencia::save(array('url' => 'http://rm.escola.test:8051', 'coligada' => '1', 'sistema' => 'S'))), 'endereço sem HTTPS é recusado');
check(is_wp_error(DRJ_Conferencia::save(array('url' => 'https://user:senha@rm.escola.test', 'coligada' => '1', 'sistema' => 'S'))), 'endereço com credenciais é recusado');
check(is_wp_error(DRJ_Conferencia::save(array('url' => 'https://rm.escola.test', 'sentenca' => 'A B', 'coligada' => '1', 'sistema' => 'S'))), 'código de consulta com espaço é recusado');
check(is_wp_error(DRJ_Conferencia::save(array('url' => 'https://rm.escola.test', 'sentenca' => 'X', 'coligada' => '1', 'sistema' => 'S', 'parametros' => 'sem igual'))), 'parâmetros fora do formato são recusados');
$saved = DRJ_Conferencia::save(array('url' => 'https://rm.escola.test:8051/api/framework/v1/consultaSQLServer/RealizaConsulta/X/1/S', 'username' => 'leitura', 'password' => 'segredo', 'sentenca' => 'CONF.REMAT', 'coligada' => '1', 'sistema' => 's', 'parametros' => 'CODPERLET_S=2027;CODCOLIGADA_N=1'));
$settings = DRJ_Conferencia::settings();
check($saved === true && $settings['url'] === 'https://rm.escola.test:8051' && $settings['sistema'] === 'S', 'URL completa colada vira o endereço base');
check($settings['password'] !== 'segredo' && strpos($settings['password'], 'segredo') === false, 'senha armazenada cifrada');
check(DRJ_Conferencia::endpoint($settings) === 'https://rm.escola.test:8051/api/framework/v1/consultaSQLServer/RealizaConsulta/CONF.REMAT/1/S?parameters=CODPERLET_S%3D2027%3BCODCOLIGADA_N%3D1', 'endereço da RealizaConsulta com parâmetros');
DRJ_Conferencia::save(array('url' => 'https://rm.escola.test:8051', 'username' => 'leitura', 'password' => '', 'sentenca' => 'CONF.REMAT', 'coligada' => '1', 'sistema' => 'S', 'parametros' => ''));
check(DRJ_Conferencia::settings()['password'] === $settings['password'], 'senha vazia mantém a senha cadastrada');

$GLOBALS['drj_http'] = array('code' => 200, 'body' => json_encode(array(array('RA' => '203279', 'VALOR_INTEGRAL' => 1523, 'DESCONTO_CONDICIONAL' => 103, 'DESCONTO_INCONDICIONAL' => 0, 'VALOR_FINAL' => 1420, 'DATAVENCIMENTO' => '2027-01-30T00:00:00'))));
$fetched = DRJ_Conferencia::fetch();
check(is_array($fetched) && $fetched[0]['valor_final'] === 1420.0, 'consulta ao RM retorna as linhas');
check($GLOBALS['drj_request'][1]['headers']['Authorization'] === 'Basic ' . base64_encode('leitura:segredo') && $GLOBALS['drj_request'][1]['redirection'] === 0, 'senha decifrada só no cabeçalho Basic, sem seguir redirecionamentos');
$GLOBALS['drj_http'] = array('code' => 401, 'body' => '');
check(is_wp_error(DRJ_Conferencia::fetch()) && strpos(DRJ_Conferencia::fetch()->get_error_message(), 'recusou o acesso') !== false, 'HTTP 401 explica o problema de acesso');
$GLOBALS['drj_http'] = array('code' => 200, 'body' => '<html>login</html>');
check(is_wp_error(DRJ_Conferencia::fetch()), 'resposta que não é JSON é recusada');
$GLOBALS['drj_http'] = new WP_Error('http_request_failed', 'cURL error 28: timeout.');
check(strpos(DRJ_Conferencia::fetch()->get_error_message(), 'não respondeu em 20 segundos') !== false && $GLOBALS['drj_request'][1]['timeout'] < 30, 'tempo esgotado explica o problema, abaixo do limite de 30 s do PHP');
$GLOBALS['drj_http'] = new WP_Error('http_request_failed', 'cURL error 60: SSL certificate problem.');
check(strpos(DRJ_Conferencia::fetch()->get_error_message(), 'SSL certificate') !== false, 'falha de conexão mostra o motivo');
$GLOBALS['drj_http'] = array('code' => 400, 'body' => '{"message":"Parâmetro CODPERLET_S não informado."}');
check(strpos(DRJ_Conferencia::fetch()->get_error_message(), 'Mensagem do RM: Parâmetro CODPERLET_S não informado.') !== false, 'erro HTTP mostra a mensagem do RM');

// Configuração salva na 4.8.x com o endereço SOAP colado (caso real).
$GLOBALS['drj_options'][DRJ_Conferencia::OPTION]['url'] = 'https://colegio.rm.cloudtotvs.com.br:8051/wsConsultaSQL/IwsConsultaSQL';
check(strpos(DRJ_Conferencia::endpoint(DRJ_Conferencia::settings()), 'https://colegio.rm.cloudtotvs.com.br:8051/api/framework/v1/consultaSQLServer/RealizaConsulta/') === 0, 'endereço SOAP já salvo é usado só como servidor e porta, sem salvar de novo');
$password = DRJ_Conferencia::settings()['password'];
DRJ_Conferencia::save(array('url' => 'https://colegio.rm.cloudtotvs.com.br:8051/wsConsultaSQL/IwsConsultaSQL?wsdl', 'username' => 'leitura', 'password' => '', 'sentenca' => 'DASHFINANCEIRO.3', 'coligada' => '1', 'sistema' => 'S'));
check(DRJ_Conferencia::settings()['url'] === 'https://colegio.rm.cloudtotvs.com.br:8051' && DRJ_Conferencia::settings()['password'] === $password, 'salvar de novo com o endereço SOAP guarda só o servidor e mantém a senha');
DRJ_Conferencia::save(array('url' => 'https://outro-rm.escola.test', 'username' => 'leitura', 'password' => '', 'sentenca' => 'CONF.REMAT', 'coligada' => '1', 'sistema' => 'S'));
check(DRJ_Conferencia::settings()['password'] === '', 'trocar o servidor exige nova senha');
echo $total . ' verificações' . PHP_EOL;
