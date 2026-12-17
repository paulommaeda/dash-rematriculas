<?php
defined('ABSPATH') || exit;

final class DRJ_Dashboard {
    public static function assets() {
        wp_enqueue_style('drj-dashboard', DRJ_URL . 'assets/css/dashboard.css', array(), DRJ_VERSION);
        wp_enqueue_style('drj-multiselect', DRJ_URL . 'assets/css/multiselect.css', array('drj-dashboard'), DRJ_VERSION);
        wp_enqueue_script('drj-xlsx', DRJ_URL . 'assets/js/xlsx-writer.js', array(), DRJ_VERSION, true);
        wp_enqueue_script('drj-multiselect', DRJ_URL . 'assets/js/multiselect.js', array(), DRJ_VERSION, true);
        wp_enqueue_script('drj-dashboard', DRJ_URL . 'assets/js/dashboard.js', array('drj-xlsx', 'drj-multiselect'), DRJ_VERSION, true);
    }

    public static function frontend_assets() {
        global $post;
        if ($post) {
            if (has_shortcode($post->post_content, 'dash_rematriculas')) self::assets();
            if (has_shortcode($post->post_content, 'dash_financeiro')) DRJ_Finance::assets();
        }
    }

    public static function admin_assets($hook) {
        if (strpos($hook, 'drj-financeiro') !== false) {
            DRJ_Finance::assets();
            return;
        }
        if (strpos($hook, 'dashboard-rematriculas') !== false || strpos($hook, 'drj-configuracoes') !== false) {
            self::assets();
        }
        if (strpos($hook, 'drj-configuracoes') !== false && current_user_can('manage_options')) {
            wp_enqueue_script('drj-erp', DRJ_URL . 'assets/js/erp.js', array(), DRJ_VERSION, true);
        }
    }

    public static function shortcode() {
        DRJ_Auth::no_cache();
        self::assets();
        // Builders podem renderizar shortcodes depois de wp_head().
        ob_start();
        if (!wp_style_is('drj-multiselect', 'done')) {
            wp_print_styles(array('drj-dashboard', 'drj-multiselect'));
        }
        if (!DRJ_Auth::can_access()) {
            include DRJ_PATH . 'templates/login.php';
        } else {
            echo self::render(true); // A saída é escapada pelos templates.
        }
        return ob_get_clean();
    }

    public static function render($frontend = false) {
        if (!DRJ_Auth::can_access()) {
            return '<p>Acesso restrito ao painel.</p>';
        }
        if (!DRJ_Database::ready()) {
            return '<p>Não foi possível preparar o banco do painel. Consulte o administrador.</p>';
        }
        self::assets();
        $view = isset($_GET['drj_visualizacao']) && is_string($_GET['drj_visualizacao']) ? sanitize_key(wp_unslash($_GET['drj_visualizacao'])) : 'ativos';
        if (!in_array($view, array('ativos', 'arquivados', 'todos'), true)) {
            $view = 'ativos';
        }
        try {
            $students = DRJ_Students::all($view);
            $archived_count = DRJ_Students::archived_count();
        } catch (Throwable $error) {
            return '<p>' . esc_html($error->getMessage()) . '</p>';
        }
        $classes = array();
        $data = array();
        // Valores individuais pertencem à conferência comercial. O dashboard
        // financeiro agregado mantém sua autorização própria em DRJ_Finance.
        $can_manage_financial = DRJ_Auth::can_access();
        foreach ($students as $student) {
            $classes[$student->turma] = true;
            $data[] = DRJ_Students::dashboard_data($student);
        }
        $classes = array_keys($classes);
        sort($classes, SORT_NATURAL | SORT_FLAG_CASE);
        $config = array('ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => DRJ_Auth::nonce(), 'students' => $data, 'classes' => $classes, 'view' => $view, 'canManageFinancial' => $can_manage_financial);
        ob_start();
        include DRJ_PATH . 'templates/dashboard.php';
        return ob_get_clean();
    }

}
