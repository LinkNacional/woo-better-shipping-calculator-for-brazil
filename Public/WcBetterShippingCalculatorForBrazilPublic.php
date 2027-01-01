<?php

namespace Lkn\WcBetterShippingCalculatorForBrazil\PublicView;

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://www.linknacional.com
 * @since      1.0.0
 *
 * @package    WcBetterShippingCalculatorForBrazil
 * @subpackage WcBetterShippingCalculatorForBrazil/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    WcBetterShippingCalculatorForBrazil
 * @subpackage WcBetterShippingCalculatorForBrazil/public
 * @author     Link Nacional <contato@linknacional.com>
 */
class WcBetterShippingCalculatorForBrazilPublic
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Verifica se o usuário tem permissão para gerenciar opções em multisite
     * 
     * @return bool
     * @since 4.7.0
     */
    private function user_can_manage_multisite_options()
    {
        if (is_multisite()) {
            // Para multisite, verifica se é super admin ou se tem permissão no site atual
            return is_super_admin() || current_user_can('manage_options');
        }
        
        return current_user_can('manage_options');
    }

    /**
     * Obtém URL do site considerando contexto multisite
     * 
     * @return string
     * @since 4.7.0
     */
    private function get_site_url()
    {
        if (is_multisite()) {
            // Para multisite, garante que obtemos a URL do site atual
            return get_home_url(get_current_blog_id());
        }
        
        return home_url();
    }

    /**
     * Obtém URL do admin-ajax.php correta para multisite
     * 
     * @return string URL do admin-ajax.php
     * @since 4.7.0
     */
    private function get_admin_ajax_url()
    {
        if (is_multisite()) {
            // Em multisite, sempre usar URL específica do site atual
            return get_admin_url(get_current_blog_id(), 'admin-ajax.php');
        }
        
        return admin_url('admin-ajax.php');
    }

    /**
     * Label do campo de telefone conforme o "Comportamento do Campo de Telefone"
     * (woo_better_calc_phone_mode). Mantém a mesma nomenclatura usada no PHP do
     * Includes (get_phone_field_label).
     *
     * @return string
     */
    private function phone_field_label()
    {
        return self::phone_field_label_for($this->phone_mode());
    }

    /**
     * Label do campo de telefone (principal) para um modo.
     *
     * @param string $phone_mode Valor de `woo_better_calc_phone_mode`.
     * @return string
     */
    public static function phone_field_label_for($phone_mode)
    {
        switch ($phone_mode) {
            case 'landline_only':
                return __('Telefone', 'woo-better-shipping-calculator-for-brazil');
            case 'cellphone_only':
                return __('Celular', 'woo-better-shipping-calculator-for-brazil');
            default:
                // "Celular e Fixo": o campo principal aceita os dois tipos.
                return __('Celular/Telefone', 'woo-better-shipping-calculator-for-brazil');
        }
    }

    /**
     * Telefone salvo, PRONTO para SEMEAR o campo: só o número, sem o DDI.
     *
     * O core/chave é `stored_phone_display_value()` — a MESMA regra do seed do
     * checkout clássico e da gravação: lixo (mais dígitos do que o E.164 permite)
     * vira vazio, número de outro país fica intacto e o Brasil sai SÓ COM O NÚMERO
     * (sem `+55`/`55` e sem máscara), que é como o pedido grava. Sem esse corte um
     * cadastro antigo reabria o campo com o DDI na frente.
     *
     * Só filtra a EXIBIÇÃO: NADA é apagado do perfil/sessão — quem recusa o número
     * inválido é a validação no envio do formulário.
     *
     * @param string $value Valor cru (com ou sem formatação).
     * @return string Valor nacional quando pode ser um telefone; '' caso contrário.
     */
    public static function sanitize_stored_phone($value)
    {
        return \Lkn\WcBetterShippingCalculatorForBrazil\Includes\WcBetterShippingCalculatorForBrazil::stored_phone_display_value($value);
    }

    /**
     * Valores já salvos dos 4 campos de telefone/celular.
     *
     * Logado → PERFIL (user meta) é a fonte da verdade; visitante → sessão. Não se
     * mistura os dois: usar a sessão como fallback do perfil fazia um telefone
     * APAGADO do perfil "voltar" no checkout (a sessão guardava o valor velho). Como
     * o sync do campo já grava no perfil (`persist_phone_values`), nada se perde.
     *
     * Os dois passam pelo `sanitize_stored_phone`, para um resíduo inválido não ser
     * semeado no campo e para um valor antigo com `+55`/máscara abrir só com o
     * número (o mesmo formato que o pedido grava).
     *
     * @return array
     */
    public function saved_phone_values()
    {
        $values = array(
            'billing_phone'      => '',
            'shipping_phone'     => '',
            'billing_cellphone'  => '',
            'shipping_cellphone' => '',
        );

        $source = null;

        if (is_user_logged_in()) {
            $user_id = get_current_user_id();
            $source  = function ($key) use ($user_id) {
                return get_user_meta($user_id, $key, true);
            };
        } elseif (function_exists('WC') && WC()->session) {
            $source = function ($key) {
                return WC()->session->get($key, '');
            };
        }

        if (! $source) {
            return $values;
        }

        foreach (array_keys($values) as $key) {
            $values[$key] = self::sanitize_stored_phone($source($key));
        }

        return $values;
    }

    /**
     * Payload `WooBetterPhoneFieldsData` dos campos de telefone/celular dos BLOCOS.
     *
     * Separado do enfileiramento para ser testável sem renderizar o checkout (o
     * enfileiramento só roda com o bloco `woocommerce/checkout` na página).
     *
     * @param array $values Valores já resolvidos (sessão/perfil) por campo:
     *                      billing_phone, shipping_phone, billing_cellphone,
     *                      shipping_cellphone.
     * @return array
     */
    public function phone_fields_config(array $values = array())
    {
        $phone_mode         = $this->phone_mode();
        $phone_mask_enabled = get_option('woo_better_calc_apply_phone_mask', get_option('woo_better_calc_contact_required', 'no'));

        return array(
            'mode'              => $phone_mode,
            'namespace'         => \Lkn\WcBetterShippingCalculatorForBrazil\Includes\WcBetterShippingCalculatorForBrazil::CELLPHONE_EXTENSION_NAMESPACE,
            'phoneNamespace'    => \Lkn\WcBetterShippingCalculatorForBrazil\Includes\WcBetterShippingCalculatorForBrazil::PHONE_EXTENSION_NAMESPACE,
            'cellphoneNamespace' => \Lkn\WcBetterShippingCalculatorForBrazil\Includes\WcBetterShippingCalculatorForBrazil::CELLPHONE_EXTENSION_NAMESPACE,
            'phoneLabel'        => self::phone_field_label_for($phone_mode),
            'cellphoneLabel'    => __('Celular', 'woo-better-shipping-calculator-for-brazil'),
            // Sufixo das labels de campo NÃO obrigatório. Usa o domínio do
            // WooCommerce de propósito: é o MESMO texto que os campos nativos exibem
            // (`sprintf('%s (optional)')` nos blocos), já traduzido no pt_BR.
            'optionalLabel'     => sprintf(' (%s)', __('optional', 'woocommerce')),
            'maskEnabled'       => $phone_mask_enabled === 'yes' ? 'true' : 'false',
            // Nos modos "Desabilitar" o telefone é do WooCommerce (sem máscara nossa).
            // Mesma regra do enfileiramento (`phone_mask_script_for`).
            'managesPhone'      => self::phone_mode_is_managed($phone_mode) ? 'true' : 'false',
            'showCountryCode'   => get_option('woo_better_calc_show_phone_country_code', 'no') === 'yes' ? 'true' : 'false',
            'validateDdd'       => get_option('woo_better_calc_validate_ddd', 'yes') === 'yes' ? 'true' : 'false',
            'required'          => get_option('woo_better_calc_contact_required', 'no') === 'yes' ? 'true' : 'false',
            'cellphoneRequired' => get_option('woo_better_calc_cellphone_required', 'no') === 'yes' ? 'true' : 'false',
            'enableCellphone'   => get_option('woo_better_calc_enable_cellphone_field', 'no') === 'yes' ? 'true' : 'false',
            'enableCellphoneShim' => get_option('woo_better_calc_enable_cellphone_shim', 'no') === 'yes' ? 'true' : 'false',
            'highlight'         => get_option('woo_better_calc_contact_field_position', 'no') === 'yes' ? 'true' : 'false',
            'billing_phone'     => isset($values['billing_phone']) ? $values['billing_phone'] : '',
            'shipping_phone'    => isset($values['shipping_phone']) ? $values['shipping_phone'] : '',
            'billing_cellphone' => isset($values['billing_cellphone']) ? $values['billing_cellphone'] : '',
            'shipping_cellphone' => isset($values['shipping_cellphone']) ? $values['shipping_cellphone'] : '',
        );
    }

    /**
     * A opção "Ocultar Checkbox S/N" está ligada?
     *
     * Ela é FILHA do "Campo de Número do Endereço" (`woo_better_calc_number_required`)
     * e vale para TODAS as superfícies do campo de Número: checkout em blocos,
     * checkout clássico/shortcode e edição de endereço da conta. Quando ligada, o
     * atalho "S/N" não é criado — e, como sem o checkbox o cliente não teria como
     * destravar o campo, o travamento automático do valor "S/N" também é desligado
     * no JS (ver `Public/js/...GutenbergNumberField.js`/`...ShortNumberField.js`).
     *
     * @return bool
     */
    public static function number_hide_sn_checkbox()
    {
        return 'yes' === get_option('woo_better_calc_number_hide_sn_checkbox', 'no');
    }

    /**
     * Modo do "Comportamento do Campo de Telefone" (woo_better_calc_phone_mode).
     *
     * @return string
     */
    private function phone_mode()
    {
        return get_option('woo_better_calc_phone_mode', 'phone_and_cellphone');
    }

    /**
     * Indica se o script de espelho Telefone → Celular (shim) do checkout clássico
     * deve ser enfileirado.
     *
     * O espelho só faz sentido quando o woo-better NÃO tem um campo "Celular"
     * VISÍVEL — ou seja, no modo "Celular e Fixo" com o bloco "Campo de Celular"
     * (`woo_better_calc_enable_cellphone_field`) DESLIGADO. Nesse cenário o
     * `billing_cellphone`/`shipping_cellphone` existe como campo ESCONDIDO (shim),
     * e o cliente digita só o telefone.
     *
     * Quando o "Campo de Celular" está LIGADO (`= 'yes'`) existe um campo visível
     * próprio — o cliente digita o celular nele — então NÃO se espelha nem enfileira
     * o script. Nos demais modos ("Somente Celular"/"Somente Fixo"/"Desabilitar")
     * também não se aplica.
     *
     * Método PURO (sem estado) para ser testável isoladamente.
     *
     * @param  string $phone_mode               Valor de `woo_better_calc_phone_mode`.
     * @param  string $enable_cellphone_field   Valor de `woo_better_calc_enable_cellphone_field` ('yes'/'no').
     * @return bool
     */
    public static function cellphone_mirror_required($phone_mode, $enable_cellphone_field, $enable_cellphone_shim = 'no')
    {
        return 'phone_and_cellphone' === $phone_mode
            && 'yes' !== $enable_cellphone_field
            && 'yes' === $enable_cellphone_shim;
    }

    /**
     * O cliente pediu o preenchimento do endereço por CEP? (sugestão OU silencioso)
     *
     * É ESTE o interruptor do recurso de CEP — não o "Destaque do Campo CEP"
     * (`woo_better_calc_cep_field_position`), que só decide onde o campo é impresso
     * (topo do formulário). Enquanto o gate era só o "Destaque", uma loja com o
     * preenchimento LIGADO e o destaque DESLIGADO não recebia nem o JS nem o CSS do
     * CEP: digitar o CEP não fazia nada — sem spinner, sem checkbox e sem mensagem
     * de erro, porque o código simplesmente não era impresso (o relato do checkout
     * do FunnelKit Aero).
     *
     * Método PURO (sem estado) para ser testável isoladamente.
     *
     * @param  string $auto_fill   Valor de `woo_better_calc_enable_auto_address_fill`.
     * @param  string $silent_fill Valor de `woo_better_calc_enable_silent_address_fill`.
     * @return bool
     */
    public static function cep_autofill_required($auto_fill, $silent_fill)
    {
        return 'yes' === $auto_fill || 'yes' === $silent_fill;
    }

    /**
     * Atalho de `cep_autofill_required()` lendo as options.
     *
     * @return bool
     */
    public static function cep_autofill_enabled()
    {
        return self::cep_autofill_required(
            get_option('woo_better_calc_enable_auto_address_fill', 'no'),
            get_option('woo_better_calc_enable_silent_address_fill', 'no')
        );
    }

    /**
     * O plugin GERENCIA o telefone nesse modo?
     *
     * Espelha `WcBetterShippingCalculatorForBrazil::phone_mode_hides_native_option()`
     * (privado no Includes) sem depender dele: os modos "Desabilitar" — "Deixar a
     * configuração nativa do WooCommerce" (`disabled`) e "Desabilitar o campo de
     * telefone" (`disabled_native`) — deixam o telefone com o WooCommerce.
     *
     * @param string $phone_mode Valor de `woo_better_calc_phone_mode`.
     * @return bool
     */
    public static function phone_mode_is_managed($phone_mode)
    {
        return ! in_array($phone_mode, array('disabled', 'disabled_native'), true);
    }

    /**
     * Bundle da MÁSCARA de telefone a enfileirar (checkout clássico e edit-address).
     *
     * - Nos dois modos "Desabilitar" o plugin não gerencia o telefone: nada a fazer.
     * - Com a opção "Telefone com Máscara e DDI" LIGADA usa o bundle com a lib
     *   (`...CheckoutPhoneMaskShortcode`, intl-tel-input + DDI).
     * - DESLIGADA usa o bundle LEVE (`...CheckoutPhoneMaskBrazil`), com a máscara
     *   brasileira (fixo/celular) e sem carregar o intl-tel-input.
     *
     * @param string $phone_mode         Comportamento do Campo de Telefone.
     * @param string $phone_mask_enabled Valor da option "Telefone com Máscara e DDI".
     * @return string Nome base do bundle (sem sufixo). Vazio = não enfileira.
     */
    public static function phone_mask_script_for($phone_mode, $phone_mask_enabled)
    {
        if (! self::phone_mode_is_managed($phone_mode)) {
            return '';
        }

        return ('yes' === $phone_mask_enabled)
            ? 'WcBetterShippingCalculatorForBrazilCheckoutPhoneMaskShortcode'
            : 'WcBetterShippingCalculatorForBrazilCheckoutPhoneMaskBrazil';
    }

    /**
     * A máscara de telefone ativa é apenas a BRASILEIRA (sem lib/DDI)?
     *
     * @param string $phone_mode         Comportamento do Campo de Telefone.
     * @param string $phone_mask_enabled Valor da option "Telefone com Máscara e DDI".
     * @return bool
     */
    public static function phone_mask_is_brazil_only($phone_mode, $phone_mask_enabled)
    {
        return 'WcBetterShippingCalculatorForBrazilCheckoutPhoneMaskBrazil' === self::phone_mask_script_for($phone_mode, $phone_mask_enabled);
    }

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       The name of the plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

    }

    /**
     * Enfileira o sanitizador universal de campos de telefone.
     *
     * Remove imediatamente caracteres inválidos (ex.: letras) nos campos de
     * telefone, tanto no campo próprio do plugin quanto no nativo do WooCommerce,
     * em todos os cenários (blocos, clássico/shortcode e edição de endereço).
     *
     * Com a máscara BR (sem lib/DDI) o sanitizador NÃO trava espaço/parênteses/
     * hífen: o cliente pode digitar livremente (inclusive números de outros países).
     * A restrição fica só no envio, pela validação.
     *
     * @since    5.0.0
     */
    private function enqueue_phone_sanitizer()
    {
        wp_enqueue_script(
            $this->plugin_name . '-phone-sanitizer',
            plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicPhoneSanitizer.COMPILED.js',
            array(),
            $this->version,
            false
        );

        wp_localize_script(
            $this->plugin_name . '-phone-sanitizer',
            'wc_better_phone_sanitizer_vars',
            array(
                // Sem lib/DDI a máscara BR não deve impedir a digitação de
                // pontuação (o cliente pode estar digitando um número de fora).
                'allowPunctuation' => self::phone_mask_is_brazil_only(
                    $this->phone_mode(),
                    get_option('woo_better_calc_apply_phone_mask', get_option('woo_better_calc_contact_required', 'no'))
                ) ? 'true' : 'false'
            )
        );
    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_styles()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in WcBetterShippingCalculatorForBrazilLoader as all of the hooks are defined
         * in that particular class.
         *
         * The WcBetterShippingCalculatorForBrazilLoader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        if (has_block('woocommerce/cart')) {
            // Bloco de cart removido - funcionalidade legacy removida
        }

        // Detecta se estamos na página de checkout (compatível com novas versões do WooCommerce)
        global $post;
        $is_checkout_page = false;
        $has_checkout_block = false;
        $is_checkout_classic = false;
        
        // Verifica se existe função is_checkout() do WooCommerce
        if (function_exists('is_checkout')) {
            $is_checkout_page = is_checkout();
        }
        
        if (isset($post) && is_a($post, 'WP_Post')) {
            $has_checkout_block = function_exists('has_block') && has_block('woocommerce/checkout', $post);
            // Se estamos na página de checkout mas não é blocos, trata como clássico/shortcode
            $is_checkout_classic = $is_checkout_page && !$has_checkout_block;
        }
        
        // Página de checkout (blocos ou clássico/shortcode)
        $is_checkout_page = $is_checkout_page || $has_checkout_block;
        
        if ($is_checkout_page) {
            $person_type = get_option('woo_better_calc_person_type_select', 'none');
                
            if ($person_type !== 'none') {
                wp_enqueue_style(
                    $this->plugin_name . '-person-type',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilPersonType.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            // Campos de Inscrição (IE/IM) no checkout em blocos: largura cheia
            // (não dividem a linha com outro campo). Só há efeito no bloco.
            $ie_field_enabled = get_option('woo_better_calc_enable_ie_field', 'no');
            $im_field_enabled = get_option('woo_better_calc_enable_im_field', 'no');
            $rg_field_enabled = get_option('woo_better_calc_enable_rg_field', 'no');
            // O RG usa a MESMA folha de estilos (largura cheia) no bloco.
            $rg_field_shows = ($rg_field_enabled === 'yes' && ($person_type === 'physical' || $person_type === 'both'));
            if (
                (
                    ($ie_field_enabled === 'yes' || $im_field_enabled === 'yes') &&
                    ($person_type === 'legal' || $person_type === 'both')
                ) || $rg_field_shows
            ) {
                wp_enqueue_style(
                    $this->plugin_name . '-inscricao-fields',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilInscricaoFields.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            $neighborhood_enabled = get_option('woo_better_calc_enable_neighborhood_field', 'no');
                
            if ($neighborhood_enabled === 'yes') {
                wp_enqueue_style(
                    $this->plugin_name . '-neighborhood',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilNeighborhood.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            // O CSS do CEP acompanha o RECURSO (sugestão/silencioso), não o
            // "Destaque do Campo CEP": este último só reposiciona o campo.
            $cep_position = get_option('woo_better_calc_cep_field_position', 'no');
            if($cep_position === 'yes' || self::cep_autofill_enabled())
            {
                wp_enqueue_style(
                    $this->plugin_name . '-checkout-postcode',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilCheckoutPostcode.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }
            wp_enqueue_style($this->plugin_name . '-phone-require', plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilPhoneRequire.COMPILED.css', array(), $this->version, 'all');

            // Campos OCULTOS do plugin no checkout clássico/shortcode (DDI do telefone
            // etc.): o WooCommerce envolve TODO campo num `<p class="form-row">` — até
            // os `type="hidden"` —, e esse wrapper herda padding/margin do formulário,
            // deixando um vão vazio entre os campos. O wrapper é marcado com a classe
            // `woo-better-hidden-field` nas definições (Includes/) e o CSS zera o
            // espaçamento. No checkout em blocos não existe esse wrapper.
            if ($is_checkout_classic && 'disabled' !== $this->phone_mode()) {
                wp_enqueue_style(
                    $this->plugin_name . '-hidden-fields',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilHiddenFields.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            // Campo "Celular" ESCONDIDO (shim) no checkout clássico/shortcode: zera o
            // espaço vertical do `.form-row` do campo oculto. Só no modo shim.
            if (
                $is_checkout_classic
                && self::cellphone_mirror_required($this->phone_mode(), get_option('woo_better_calc_enable_cellphone_field', 'no'), get_option('woo_better_calc_enable_cellphone_shim', 'no'))
            ) {
                wp_enqueue_style(
                    $this->plugin_name . '-cellphone-shim',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilCellphoneShim.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

        }

        // CSS para página de edição de endereços da conta
        $is_edit_address = false;
        if (function_exists('is_wc_endpoint_url')) {
            $is_edit_address = is_wc_endpoint_url('edit-address');
        } else if (isset($_GET['edit-address'])) {
            $is_edit_address = true;
        }

        if ($is_edit_address) {
            // CSS obrigatório para intl-tel-input na página de edição de endereços
            wp_enqueue_style(
                $this->plugin_name . '-edit-address-phone-require',
                plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilPhoneRequire.COMPILED.css',
                array(),
                $this->version,
                'all'
            );

            // CSS adicional para intl-tel-input funcionalidade completa
            wp_enqueue_style(
                $this->plugin_name . '-edit-address-checkout-phone-required',
                plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilCheckoutPhoneRequired.COMPILED.css',
                array(),
                $this->version,
                'all'
            );

            // Campos OCULTOS do plugin na edição de endereço (DDI do telefone): o
            // WooCommerce envolve todo campo num `<p class="form-row">`, inclusive os
            // `type="hidden"`, e o wrapper herda padding/margin do formulário.
            if ('disabled' !== $this->phone_mode()) {
                wp_enqueue_style(
                    $this->plugin_name . '-edit-address-hidden-fields',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilHiddenFields.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            $person_type = get_option('woo_better_calc_person_type_select', 'none');
            if ($person_type !== 'none') {
                wp_enqueue_style(
                    $this->plugin_name . '-edit-address-person-type',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilPersonType.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            $neighborhood_enabled = get_option('woo_better_calc_enable_neighborhood_field', 'no');
            if ($neighborhood_enabled === 'yes') {
                wp_enqueue_style(
                    $this->plugin_name . '-edit-address-neighborhood',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilNeighborhood.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            $cep_position = get_option('woo_better_calc_cep_field_position', 'no');
            if ($cep_position === 'yes' || self::cep_autofill_enabled()) {
                wp_enqueue_style(
                    $this->plugin_name . '-edit-address-postcode',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilCheckoutPostcode.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }

            // Campo "Celular" ESCONDIDO (shim): zera o espaço vertical do `.form-row`
            // do campo oculto na edição de endereço. Só no modo shim.
            if (self::cellphone_mirror_required($this->phone_mode(), get_option('woo_better_calc_enable_cellphone_field', 'no'), get_option('woo_better_calc_enable_cellphone_shim', 'no'))) {
                wp_enqueue_style(
                    $this->plugin_name . '-edit-address-cellphone-shim',
                    plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilCellphoneShim.COMPILED.css',
                    array(),
                    $this->version,
                    'all'
                );
            }
        }

        // Tela de pedido (recebido / "ver pedido"): bloco "Informações adicionais".
        //
        // O bloco reaproveita as classes canônicas do WooCommerce, então herda a barra
        // do título e as margens do tema; só a CAIXA do conteúdo é nossa (no core ela
        // pertence ao `table.shop_table`/`address`) — daí esta folha de estilos, que
        // só é carregada onde o bloco aparece.
        if (
            (function_exists('is_order_received_page') && is_order_received_page())
            || (function_exists('is_view_order_page') && is_view_order_page())
        ) {
            wp_enqueue_style(
                $this->plugin_name . '-order-details',
                plugin_dir_url(__FILE__) . 'cssCompiled/WcBetterShippingCalculatorForBrazilOrderDetails.COMPILED.css',
                array(),
                $this->version,
                'all'
            );
        }
    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {
        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in WcBetterShippingCalculatorForBrazilLoader as all of the hooks are defined
         * in that particular class.
         *
         * The WcBetterShippingCalculatorForBrazilLoader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */
        
        // Detecta se estamos na página de checkout (compatível com novas versões do WooCommerce)
        global $post;
        $is_checkout_page = false;
        $has_checkout_block = false;
        $is_checkout_classic = false;
        
        // Verifica se existe função is_checkout() do WooCommerce
        if (function_exists('is_checkout')) {
            $is_checkout_page = is_checkout();
        }
        
        if (isset($post) && is_a($post, 'WP_Post')) {
            $has_checkout_block = function_exists('has_block') && has_block('woocommerce/checkout', $post);
            // Se estamos na página de checkout mas não é blocos, trata como clássico/shortcode
            $is_checkout_classic = $is_checkout_page && !$has_checkout_block;
        }
        
        // Página de checkout (blocos ou clássico/shortcode)
        $is_checkout_page = $is_checkout_page || $has_checkout_block;
        
        $cep_position = get_option('woo_better_calc_cep_field_position', 'no');
        $fill_checkout_address = get_option('woo_better_calc_enable_auto_address_fill', 'no');
        $phone_mask_enabled = get_option('woo_better_calc_apply_phone_mask', get_option('woo_better_calc_contact_required', 'no'));
        $phone_highlight = get_option('woo_better_calc_contact_field_position', 'no');

        if (has_block('woocommerce/checkout')) {
            $number_field = get_option('woo_better_calc_number_required', 'no');

            // Registrar script para campos de pessoa física/jurídica no checkout de blocos
            $person_type = get_option('woo_better_calc_person_type_select', 'none');
            
            if ($person_type !== 'none') {
                // Obter dados de sessão para pessoa física/jurídica
                $billing_persontype = '';
                $billing_cpf = '';
                $billing_cnpj = '';
                $billing_company = '';
                $billing_document = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_persontype = get_user_meta($user_id, 'billing_persontype', true);
                        $billing_cpf = get_user_meta($user_id, 'billing_cpf', true);
                        $billing_cnpj = get_user_meta($user_id, 'billing_cnpj', true);
                        $billing_company = get_user_meta($user_id, 'billing_company', true);
                        $billing_document = get_user_meta($user_id, 'billing_document', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_persontype)) {
                        $billing_persontype = WC()->session->get('billing_persontype', '');
                    }
                    if (empty($billing_cpf)) {
                        $billing_cpf = WC()->session->get('billing_cpf', '');
                    }
                    if (empty($billing_cnpj)) {
                        $billing_cnpj = WC()->session->get('billing_cnpj', '');
                    }
                    if (empty($billing_company)) {
                        $billing_company = WC()->session->get('billing_company', '');
                    }
                    if (empty($billing_document)) {
                        $billing_document = WC()->session->get('billing_document', '');
                    }
                }

                // Construir campo documento unificado baseado no tipo de pessoa (sempre reconstruir)
                if ($billing_persontype === '1' && !empty($billing_cpf)) {
                    // Pessoa física - usar CPF
                    $billing_document = $billing_cpf;
                } elseif ($billing_persontype === '2' && !empty($billing_cnpj)) {
                    // Pessoa jurídica - usar CNPJ
                    $billing_document = $billing_cnpj;
                } elseif (empty($billing_persontype)) {
                    // Fallback quando não há tipo definido - usar documento salvo ou qualquer disponível
                    if (empty($billing_document)) {
                        if (!empty($billing_cpf)) {
                            $billing_document = $billing_cpf;
                        } elseif (!empty($billing_cnpj)) {
                            $billing_document = $billing_cnpj;
                        }
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-person-type',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergPersonType.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-person-type',
                    'WooBetterPersonTypeData',
                    array(
                        'billing_persontype' => $billing_persontype,
                        'billing_cpf' => $billing_cpf,
                        'billing_cnpj' => $billing_cnpj,
                        'billing_company' => $billing_company,
                        'billing_document' => $billing_document,
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-person-type',
                    'WooBetterPersonTypeConfig',
                    array(
                        'person_type' => $person_type,
                        'show_select' => ($person_type === 'both'), // Só mostrar select quando for 'both'
                        'company_field_behavior' => get_option('woo_better_calc_company_field_behavior', 'dynamic')
                    )
                );
            }

            if ($number_field === 'yes') {

                $billing_number = '';
                $shipping_number = '';
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_number = get_user_meta($user_id, 'billing_number', true);
                        $shipping_number = get_user_meta($user_id, 'shipping_number', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_number)) {
                        $billing_number = WC()->session->get('billing_number');
                    }
                    if (empty($shipping_number)) {
                        $shipping_number = WC()->session->get('shipping_number');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-number-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergNumberField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-number-field',
                    'WooBetterNumberData',
                    array(
                        'billing_number' => $billing_number,
                        'shipping_number' => $shipping_number,
                        // Opção "Ocultar Checkbox S/N": o JS não cria o atalho
                        // (nem trava o campo quando o valor salvo é "S/N").
                        'hideSnCheckbox' => self::number_hide_sn_checkbox() ? 'true' : 'false'
                    )
                );
            }

            // Registrar script para campo de Inscrição Estadual (IE) no checkout de blocos
            $ie_field_enabled = get_option('woo_better_calc_enable_ie_field', 'no');
            if ($ie_field_enabled === 'yes' && ($person_type === 'legal' || $person_type === 'both')) {
                $billing_ie = '';

                if (function_exists('WC') && WC()->session) {
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_ie = get_user_meta($user_id, 'billing_ie', true);
                    }

                    if (empty($billing_ie)) {
                        $billing_ie = WC()->session->get('billing_ie', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-ie-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergIEField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-ie-field',
                    'WooBetterIEData',
                    array(
                        'billing_ie' => sanitize_text_field($billing_ie),
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-ie-field',
                    'WooBetterIEConfig',
                    array(
                        'person_type' => $person_type,
                    )
                );
            }

            // Registrar script para campo de Inscrição Municipal (IM) no checkout de blocos
            $im_field_enabled = get_option('woo_better_calc_enable_im_field', 'no');
            if ($im_field_enabled === 'yes' && ($person_type === 'legal' || $person_type === 'both')) {
                $billing_im = '';

                if (function_exists('WC') && WC()->session) {
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_im = get_user_meta($user_id, 'billing_im', true);
                    }

                    if (empty($billing_im)) {
                        $billing_im = WC()->session->get('billing_im', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-im-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergIMField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-im-field',
                    'WooBetterIMData',
                    array(
                        'billing_im' => sanitize_text_field($billing_im),
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-im-field',
                    'WooBetterIMConfig',
                    array(
                        'person_type' => $person_type,
                    )
                );
            }

            // Registrar script para o campo RG no checkout de blocos (vinculado ao CPF)
            $rg_field_enabled = get_option('woo_better_calc_enable_rg_field', 'no');
            if ($rg_field_enabled === 'yes' && ($person_type === 'physical' || $person_type === 'both')) {
                $billing_rg = '';

                if (function_exists('WC') && WC()->session) {
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_rg = get_user_meta($user_id, 'billing_rg', true);
                    }

                    if (empty($billing_rg)) {
                        $billing_rg = WC()->session->get('billing_rg', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-rg-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergRGField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-rg-field',
                    'WooBetterRGData',
                    array(
                        'billing_rg' => sanitize_text_field($billing_rg),
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-rg-field',
                    'WooBetterRGConfig',
                    array(
                        'person_type' => $person_type,
                        'required'    => ('yes' === get_option('woo_better_calc_rg_required', 'no')),
                    )
                );
            }

            // Registrar script para campos de bairro no checkout de blocos
            $neighborhood_enabled = get_option('woo_better_calc_enable_neighborhood_field', 'no');
            
            if ($neighborhood_enabled === 'yes') {
                // Obter dados de sessão para campos de bairro
                $billing_neighborhood = '';
                $shipping_neighborhood = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_neighborhood = get_user_meta($user_id, 'billing_neighborhood', true);
                        $shipping_neighborhood = get_user_meta($user_id, 'shipping_neighborhood', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_neighborhood)) {
                        $billing_neighborhood = WC()->session->get('billing_neighborhood', '');
                    }
                    if (empty($shipping_neighborhood)) {
                        $shipping_neighborhood = WC()->session->get('shipping_neighborhood', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-neighborhood',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergNeighborhood.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-neighborhood',
                    'WooBetterNeighborhoodData',
                    array(
                        'billing_neighborhood' => $billing_neighborhood,
                        'shipping_neighborhood' => $shipping_neighborhood
                    )
                );
            }

            // Campos de telefone/celular no checkout em BLOCOS. O campo nativo do
            // WooCommerce fica sempre oculto (o plugin assume o controle do telefone) e
            // os campos são gerados via JS — um script por campo — conforme o
            // "Comportamento do Campo de Telefone". No clássico/shortcode a criação é
            // via hook (woocommerce_billing_fields).
            //
            // No modo "Desabilitar" não geramos campo de telefone, MAS o "Campo de
            // Celular" (enable_cellphone_field) pode adicionar um "Celular" SEPARADO
            // (mantendo o telefone nativo) — por isso também entramos aqui nesse caso.
            if ( 'disabled' !== $this->phone_mode() || get_option('woo_better_calc_enable_cellphone_field', 'no') === 'yes' ) {
                $phone_fields_config = $this->phone_fields_config($this->saved_phone_values());

                // Um script por campo, conforme o modo.
                $phone_field_scripts = array();
                if ('landline_only' === $this->phone_mode()) {
                    $phone_field_scripts[] = 'WcBetterShippingCalculatorForBrazilPublicGutenbergPhoneFieldLandline';
                } elseif ('cellphone_only' === $this->phone_mode()) {
                    $phone_field_scripts[] = 'WcBetterShippingCalculatorForBrazilPublicGutenbergCellphoneFieldOnly';
                } elseif ('phone_and_cellphone' === $this->phone_mode()) {
                    $phone_field_scripts[] = 'WcBetterShippingCalculatorForBrazilPublicGutenbergPhoneFieldBoth';
                    if ('yes' === get_option('woo_better_calc_enable_cellphone_field', 'no')) {
                        $phone_field_scripts[] = 'WcBetterShippingCalculatorForBrazilPublicGutenbergCellphoneFieldBoth';
                    }
                } elseif ('disabled' === $this->phone_mode()) {
                    // "Desabilitar" + "Campo de Celular": o telefone é o NATIVO (não
                    // injetamos campo de telefone) e o "Celular" é um campo SEPARADO.
                    $phone_field_scripts[] = 'WcBetterShippingCalculatorForBrazilPublicGutenbergCellphoneFieldDisabled';
                }

                $config_localized = false;
                foreach ($phone_field_scripts as $script_name) {
                    $handle = $this->plugin_name . '-field-' . strtolower(preg_replace('/^.*Gutenberg/', '', $script_name));

                    wp_enqueue_style(
                        $handle,
                        plugin_dir_url(__FILE__) . 'cssCompiled/' . $script_name . '.COMPILED.css',
                        array(),
                        $this->version,
                        'all'
                    );

                    wp_enqueue_script(
                        $handle,
                        plugin_dir_url(__FILE__) . 'jsCompiled/' . $script_name . '.COMPILED.js',
                        array(),
                        $this->version,
                        false
                    );

                    // O config é o mesmo p/ todos os scripts; localiza uma vez.
                    if (!$config_localized) {
                        wp_localize_script($handle, 'WooBetterPhoneFieldsData', $phone_fields_config);
                        $config_localized = true;
                    }
                }
            }
            
            // Registrar script para campo de data de nascimento no checkout de blocos
            $birthdate_enabled = get_option('woo_better_calc_enable_birthdate_field', 'no');
            
            if ($birthdate_enabled === 'yes') {
                // Obter dados de sessão para campo de data de nascimento
                $billing_birthdate = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_birthdate = get_user_meta($user_id, 'billing_birthdate', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_birthdate)) {
                        $billing_birthdate = WC()->session->get('billing_birthdate', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-birthdate',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergBirthdate.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-birthdate',
                    'WooBetterBirthdateData',
                    array(
                        'billing_birthdate' => $billing_birthdate,
                        'birthdate_required' => get_option('woo_better_calc_birthdate_required', 'yes') === 'yes'
                    )
                );
            }
            
            // Registrar script para campo de gênero no checkout de blocos
            $gender_enabled = get_option('woo_better_calc_enable_gender_field', 'no');
            
            if ($gender_enabled === 'yes') {
                // Obter dados de sessão para campo de gênero
                $billing_gender = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_gender = get_user_meta($user_id, 'billing_gender', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_gender)) {
                        $billing_gender = WC()->session->get('billing_gender', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-gutenberg-gender',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergGender.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-gutenberg-gender',
                    'WooBetterGenderData',
                    array(
                        'billing_gender' => $billing_gender
                    )
                );
            }

            // Registrar script para detecção de checkbox "Usar mesmo endereço para faturamento"
            wp_enqueue_script(
                $this->plugin_name . '-gutenberg-shipping-as-billing',
                plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicGutenbergShippingAsBilling.COMPILED.js',
                array('wp-data'),
                $this->version,
                true
            );
        }

        // Registrar scripts para checkout shortcode (tradicional)
        if ($is_checkout_classic) {
            $person_type = get_option('woo_better_calc_person_type_select', 'none');
            
            if ($person_type !== 'none') {
                // Obter dados de sessão para pessoa física/jurídica
                $billing_persontype = '';
                $billing_cpf = '';
                $billing_cnpj = '';
                $billing_document = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_persontype = get_user_meta($user_id, 'billing_persontype', true);
                        $billing_cpf = get_user_meta($user_id, 'billing_cpf', true);
                        $billing_cnpj = get_user_meta($user_id, 'billing_cnpj', true);
                        $billing_document = get_user_meta($user_id, 'billing_document', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_persontype)) {
                        $billing_persontype = WC()->session->get('billing_persontype', '');
                    }
                    if (empty($billing_cpf)) {
                        $billing_cpf = WC()->session->get('billing_cpf', '');
                    }
                    if (empty($billing_cnpj)) {
                        $billing_cnpj = WC()->session->get('billing_cnpj', '');
                    }
                    if (empty($billing_document)) {
                        $billing_document = WC()->session->get('billing_document', '');
                    }
                }

                // Construir campo documento unificado baseado no tipo de pessoa (sempre reconstruir)
                if ($billing_persontype === '1' && !empty($billing_cpf)) {
                    // Pessoa física - usar CPF
                    $billing_document = $billing_cpf;
                } elseif ($billing_persontype === '2' && !empty($billing_cnpj)) {
                    // Pessoa jurídica - usar CNPJ
                    $billing_document = $billing_cnpj;
                } elseif (empty($billing_persontype)) {
                    // Fallback quando não há tipo definido - usar documento salvo ou qualquer disponível
                    if (empty($billing_document)) {
                        if (!empty($billing_cpf)) {
                            $billing_document = $billing_cpf;
                        } elseif (!empty($billing_cnpj)) {
                            $billing_document = $billing_cnpj;
                        }
                    }
                }    

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-person-type',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodePersonType.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-person-type',
                    'WooBetterPersonTypeData',
                    array(
                        'billing_persontype' => $billing_persontype,
                        'billing_cpf' => $billing_cpf,
                        'billing_cnpj' => $billing_cnpj,
                        'billing_document' => $billing_document
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-person-type',
                    'WooBetterPersonTypeConfig',
                    array(
                        'person_type' => $person_type,
                        'show_select' => ($person_type === 'both'), // Só mostrar select quando for 'both'
                        'company_field_behavior' => get_option('woo_better_calc_company_field_behavior', 'dynamic')
                    )
                );
            }

            // Registrar script para campo de Inscrição Estadual (IE) no checkout shortcode (tradicional)
            $ie_field_enabled = get_option('woo_better_calc_enable_ie_field', 'no');
            $person_type_for_ie = get_option('woo_better_calc_person_type_select', 'none');

            if ($ie_field_enabled === 'yes' && ($person_type_for_ie === 'legal' || $person_type_for_ie === 'both')) {
                $billing_ie = '';

                if (function_exists('WC') && WC()->session) {
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_ie = get_user_meta($user_id, 'billing_ie', true);
                    }

                    if (empty($billing_ie)) {
                        $billing_ie = WC()->session->get('billing_ie', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-ie-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeIEField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-ie-field',
                    'WooBetterIEData',
                    array(
                        'billing_ie' => sanitize_text_field($billing_ie)
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-ie-field',
                    'WooBetterIEConfig',
                    array(
                        'person_type' => $person_type_for_ie
                    )
                );
            }

            // Registrar script para campo de Inscrição Municipal (IM) no checkout shortcode (tradicional)
            $im_field_enabled = get_option('woo_better_calc_enable_im_field', 'no');
            $person_type_for_im = get_option('woo_better_calc_person_type_select', 'none');

            if ($im_field_enabled === 'yes' && ($person_type_for_im === 'legal' || $person_type_for_im === 'both')) {
                $billing_im = '';

                if (function_exists('WC') && WC()->session) {
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_im = get_user_meta($user_id, 'billing_im', true);
                    }

                    if (empty($billing_im)) {
                        $billing_im = WC()->session->get('billing_im', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-im-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeIMField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-im-field',
                    'WooBetterIMData',
                    array(
                        'billing_im' => sanitize_text_field($billing_im)
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-im-field',
                    'WooBetterIMConfig',
                    array(
                        'person_type' => $person_type_for_im
                    )
                );
            }

            // Registrar script para o campo RG no checkout shortcode (tradicional)
            $rg_field_enabled = get_option('woo_better_calc_enable_rg_field', 'no');
            $person_type_for_rg = get_option('woo_better_calc_person_type_select', 'none');

            if ($rg_field_enabled === 'yes' && ($person_type_for_rg === 'physical' || $person_type_for_rg === 'both')) {
                $billing_rg = '';

                if (function_exists('WC') && WC()->session) {
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_rg = get_user_meta($user_id, 'billing_rg', true);
                    }

                    if (empty($billing_rg)) {
                        $billing_rg = WC()->session->get('billing_rg', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-rg-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeRGField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-rg-field',
                    'WooBetterRGData',
                    array(
                        'billing_rg' => sanitize_text_field($billing_rg)
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-rg-field',
                    'WooBetterRGConfig',
                    array(
                        'person_type' => $person_type_for_rg,
                        'required'    => ('yes' === get_option('woo_better_calc_rg_required', 'no')),
                    )
                );
            }
            
            // Registrar script para campos de bairro no checkout shortcode (tradicional)
            $neighborhood_enabled = get_option('woo_better_calc_enable_neighborhood_field', 'no');
            
            if ($neighborhood_enabled === 'yes') {
                // Obter dados de sessão para campos de bairro
                $billing_neighborhood = '';
                $shipping_neighborhood = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_neighborhood = get_user_meta($user_id, 'billing_neighborhood', true);
                        $shipping_neighborhood = get_user_meta($user_id, 'shipping_neighborhood', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_neighborhood)) {
                        $billing_neighborhood = WC()->session->get('billing_neighborhood', '');
                    }
                    if (empty($shipping_neighborhood)) {
                        $shipping_neighborhood = WC()->session->get('shipping_neighborhood', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-neighborhood',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeNeighborhood.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-neighborhood',
                    'WooBetterNeighborhoodData',
                    array(
                        'billing_neighborhood' => $billing_neighborhood,
                        'shipping_neighborhood' => $shipping_neighborhood
                    )
                );
            }
            
            // Registrar script para campo de data de nascimento no checkout shortcode (tradicional)
            $birthdate_enabled = get_option('woo_better_calc_enable_birthdate_field', 'no');
            
            if ($birthdate_enabled === 'yes') {
                // Obter dados de sessão para campo de data de nascimento
                $billing_birthdate = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_birthdate = get_user_meta($user_id, 'billing_birthdate', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_birthdate)) {
                        $billing_birthdate = WC()->session->get('billing_birthdate', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-birthdate',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeBirthdate.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-birthdate',
                    'wc_better_checkout_shortcode_birthdate_vars',
                    array(
                        'billing_birthdate' => $billing_birthdate,
                        'birthdate_required' => get_option('woo_better_calc_birthdate_required', 'yes') === 'yes'
                    )
                );
            }
            
            // Registrar script para campo de gênero no checkout clássico
            $gender_enabled = get_option('woo_better_calc_enable_gender_field', 'no');
            
            if ($gender_enabled === 'yes') {
                // Obter dados de sessão para campo de gênero
                $billing_gender = '';
                
                if (function_exists('WC') && WC()->session) {
                    // Se usuário está logado, pega dados dos meta do usuário
                    if (is_user_logged_in()) {
                        $user_id = get_current_user_id();
                        $billing_gender = get_user_meta($user_id, 'billing_gender', true);
                    }
                    
                    // Fallback para sessão se não há dados do usuário
                    if (empty($billing_gender)) {
                        $billing_gender = WC()->session->get('billing_gender', '');
                    }
                }

                wp_enqueue_script(
                    $this->plugin_name . '-shortcode-gender',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeGender.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-shortcode-gender',
                    'wc_better_checkout_shortcode_gender_vars',
                    array(
                        'billing_gender' => $billing_gender
                    )
                );
            }
        }


        if ($is_checkout_page) {
            // Sanitizador universal de telefone (campo próprio + nativo, todos os cenários).
            // No modo "Desabilitar" não mexemos no telefone nativo → não enfileira.
            if ('disabled' !== $this->phone_mode()) {
                $this->enqueue_phone_sanitizer();
            }

            $number_field = get_option('woo_better_calc_number_required', 'no');
            $billing_number = '';
            $shipping_number = '';
            if (function_exists('WC') && WC()->session) {
                // Se usuário está logado, pega dados dos meta do usuário
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_number = get_user_meta($user_id, 'billing_number', true);
                    $shipping_number = get_user_meta($user_id, 'shipping_number', true);
                }
                
                // Fallback para sessão se não há dados do usuário
                if (empty($billing_number)) {
                    $billing_number = WC()->session->get('billing_number');
                }
                if (empty($shipping_number)) {
                    $shipping_number = WC()->session->get('shipping_number');
                }
            }

            // Usando variável já definida no topo da função
            // Gate do RECURSO (não do destaque do campo): com o preenchimento ligado, o
            // script precisa existir no checkout mesmo com o CEP fora do topo.
            if(($cep_position === 'yes' || self::cep_autofill_enabled()) && !$is_checkout_classic)
            {
                wp_enqueue_script(
                    $this->plugin_name . '-checkout-postcode',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilCheckoutPostcode.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-checkout-postcode',
                    'wc_better_checkout_vars',
                    array(
                        'ajax_url'             => $this->get_admin_ajax_url(),
                        'fill_checkout_address' => $fill_checkout_address,
                        'silent_address_fill'  => get_option('woo_better_calc_enable_silent_address_fill', 'no'),
                        // Só o "Destaque do Campo CEP" move o campo/bloco para o topo.
                        'cep_highlight'        => $cep_position,
                        'billing_number'       => $billing_number,
                        'shipping_number'      => $shipping_number,
                        'nonce'                => wp_create_nonce('wc_better_insert_address')
                    )
                );
            }

            if(($cep_position === 'yes' || self::cep_autofill_enabled()) && $is_checkout_classic)
            {
                wp_enqueue_script(
                    $this->plugin_name . '-checkout-postcode-shortcode',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilCheckoutPostcodeShortcode.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-checkout-postcode-shortcode',
                    'wc_better_checkout_vars_shortcode',
                    array(
                        'ajax_url'             => $this->get_admin_ajax_url(),
                        'fill_checkout_address' => $fill_checkout_address,
                        'silent_address_fill'   => get_option('woo_better_calc_enable_silent_address_fill', 'no'),
                        // Reaproveitado pelo script do checkout em blocos.
                        'cep_highlight'        => $cep_position,
                        'billing_number'       => $billing_number,
                        'shipping_number'      => $shipping_number,
                        'nonce'                => wp_create_nonce('wc_better_insert_address')
                    )
                );
            }

            // Máscara de telefone no checkout clássico/shortcode. Só quando o
            // woo-better gerencia o telefone (nos dois modos "Desabilitar" não há
            // telefone do plugin para formatar).
            //
            // Com "Telefone com Máscara e DDI" DESLIGADA o script continua sendo
            // necessário — mas usa um bundle LEVE (`...PhoneMaskBrazil`), sem a lib
            // do intl-tel-input: só a MÁSCARA BRASILEIRA (fixo/celular).
            $phone_mask_script = self::phone_mask_script_for($this->phone_mode(), $phone_mask_enabled);

            if ($is_checkout_classic && '' !== $phone_mask_script) {

                // O bundle sem lib não tem CSS (nada de bandeira/DDI para estilizar).
                if ($phone_mask_enabled === 'yes') {
                    wp_enqueue_style(
                        $this->plugin_name . '-checkout-phone-mask-shortcode',
                        plugin_dir_url(__FILE__) . 'cssCompiled/' . $phone_mask_script . '.COMPILED.css',
                        array(),
                        $this->version,
                        'all'
                    );
                }

                wp_enqueue_script(
                    $this->plugin_name . '-checkout-phone-mask-shortcode',
                    plugin_dir_url(__FILE__) . 'jsCompiled/' . $phone_mask_script . '.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );
                
                // DDI salvo em sessão (mesma fonte usada no checkout em blocos).
                // O checkout clássico/shortcode precisa disso para restaurar a
                // bandeira correta quando o número não traz o DDI explícito.
                $shortcode_billing_country = '+55';
                $shortcode_shipping_country = '+55';
                if (function_exists('WC') && WC()->session) {
                    $shortcode_billing_country = WC()->session->get('billing_phone_country_code', '');
                    $shortcode_shipping_country = WC()->session->get('shipping_phone_country_code', '');
                }
                $shortcode_billing_country = $shortcode_billing_country ? $shortcode_billing_country : '+55';
                $shortcode_shipping_country = $shortcode_shipping_country ? $shortcode_shipping_country : '+55';

                wp_localize_script(
                    $this->plugin_name . '-checkout-phone-mask-shortcode',
                    'wc_better_checkout_phone_mask_vars',
                    array(
                        'highlightPhone' => $phone_highlight === 'yes' ? 'true' : 'false',
                        'phoneMaskEnabled' => $phone_mask_enabled === 'yes' ? 'true' : 'false',
                        'phoneRequired' => get_option('woo_better_calc_contact_required', 'no') === 'yes' ? 'true' : 'false',
                        'showCountryCode' => get_option('woo_better_calc_show_phone_country_code', 'no') === 'yes' ? 'true' : 'false',
                        'validateDdd' => get_option('woo_better_calc_validate_ddd', 'yes') === 'yes' ? 'true' : 'false',
                        'billingCountry' => $shortcode_billing_country,
                        'shippingCountry' => $shortcode_shipping_country,
                        'phoneMode' => get_option('woo_better_calc_phone_mode', 'phone_and_cellphone')
                    )
                );
            }

            // Espelho Telefone → Celular (shim) no checkout clássico/shortcode.
            // No modo "Celular e Fixo" com o "Campo de Celular" DESLIGADO o plugin
            // registra `billing_cellphone`/`shipping_cellphone` como campo ESCONDIDO
            // (compatibilidade PagBank/Asaas/NFe). Este script copia o valor do
            // telefone para o campo escondido enquanto o cliente digita, para o
            // valor também chegar no `$_POST` — o espelho/normalização no servidor
            // (handle_cellphone_posted_data) continua valendo.
            //
            // IMPORTANTE: com o "Campo de Celular" (woo_better_calc_enable_cellphone_field)
            // LIGADO existe um campo visível próprio e o script NÃO deve rodar — por isso
            // nem é enfileirado (ver cellphone_mirror_required()).
            $is_cellphone_shim = self::cellphone_mirror_required(
                $this->phone_mode(),
                get_option('woo_better_calc_enable_cellphone_field', 'no'),
                get_option('woo_better_calc_enable_cellphone_shim', 'no')
            );

            if ($is_cellphone_shim && $is_checkout_classic) {
                wp_enqueue_script(
                    $this->plugin_name . '-checkout-cellphone-mirror-shortcode',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilCheckoutCellphoneMirrorShortcode.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-checkout-cellphone-mirror-shortcode',
                    'wc_better_cellphone_mirror_vars',
                    array(
                        'enabled' => true
                    )
                );
            }

            if ($number_field === 'yes' && $is_checkout_classic) {
                wp_enqueue_script(
                    $this->plugin_name . '-short-number-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortNumberField.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                 wp_localize_script(
                    $this->plugin_name . '-short-number-field',
                    'wc_better_checkout_shortcode_number_vars',
                    array(
                        'billing_number' => $billing_number,
                        'shipping_number' => $shipping_number,
                        // Opção "Ocultar Checkbox S/N": não injeta o atalho e não
                        // trava o campo quando o valor salvo é "S/N".
                        'hideSnCheckbox' => self::number_hide_sn_checkbox() ? 'true' : 'false'
                    )
                );
            }

        }

        // Scripts para página de edição de endereços da conta
        $is_edit_address = false;
        if (function_exists('is_wc_endpoint_url')) {
            $is_edit_address = is_wc_endpoint_url('edit-address');
        } else if (isset($_GET['edit-address'])) {
            $is_edit_address = true;
        }

        if ($is_edit_address) {
            // Sanitizador universal de telefone (edição de endereço da conta).
            // No modo "Desabilitar" não mexemos no telefone nativo → não enfileira.
            if ('disabled' !== $this->phone_mode()) {
                $this->enqueue_phone_sanitizer();
            }

            // Scripts de pessoa física/jurídica
            $person_type = get_option('woo_better_calc_person_type_select', 'none');
            
            if ($person_type !== 'none') {
                // Obter dados do usuário para pessoa física/jurídica
                $billing_persontype = '';
                $billing_cpf = '';
                $billing_cnpj = '';
                $billing_document = '';
                
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_persontype = get_user_meta($user_id, 'billing_persontype', true);
                    $billing_cpf = get_user_meta($user_id, 'billing_cpf', true);
                    $billing_cnpj = get_user_meta($user_id, 'billing_cnpj', true);
                    $billing_document = get_user_meta($user_id, 'billing_document', true);
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-person-type',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodePersonType.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-person-type',
                    'WooBetterPersonTypeData',
                    array(
                        'billing_persontype' => $billing_persontype,
                        'billing_cpf' => $billing_cpf,
                        'billing_cnpj' => $billing_cnpj,
                        'billing_document' => $billing_document
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-person-type',
                    'WooBetterPersonTypeConfig',
                    array(
                        'person_type' => $person_type,
                        'show_select' => ($person_type === 'both'),
                        'company_field_behavior' => get_option('woo_better_calc_company_field_behavior', 'dynamic')
                    )
                );
            }

            // Script para campo de Inscrição Estadual (IE) na edição de endereço de cobrança
            $ie_field_enabled = get_option('woo_better_calc_enable_ie_field', 'no');
            $person_type_for_ie = get_option('woo_better_calc_person_type_select', 'none');

            if (
                $ie_field_enabled === 'yes' &&
                ($person_type_for_ie === 'legal' || $person_type_for_ie === 'both')
            ) {
                $billing_ie = '';

                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_ie = get_user_meta($user_id, 'billing_ie', true);
                }

                if (empty($billing_ie) && function_exists('WC') && WC()->session) {
                    $billing_ie = WC()->session->get('billing_ie', '');
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-ie-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeIEField.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-ie-field',
                    'WooBetterIEData',
                    array(
                        'billing_ie' => sanitize_text_field($billing_ie)
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-ie-field',
                    'WooBetterIEConfig',
                    array(
                        'person_type' => $person_type_for_ie
                    )
                );
            }

            // Script para campo de Inscrição Municipal (IM) na edição de endereço de cobrança
            $im_field_enabled = get_option('woo_better_calc_enable_im_field', 'no');
            $person_type_for_im = get_option('woo_better_calc_person_type_select', 'none');

            if (
                $im_field_enabled === 'yes' &&
                ($person_type_for_im === 'legal' || $person_type_for_im === 'both')
            ) {
                $billing_im = '';

                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_im = get_user_meta($user_id, 'billing_im', true);
                }

                if (empty($billing_im) && function_exists('WC') && WC()->session) {
                    $billing_im = WC()->session->get('billing_im', '');
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-im-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeIMField.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-im-field',
                    'WooBetterIMData',
                    array(
                        'billing_im' => sanitize_text_field($billing_im)
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-im-field',
                    'WooBetterIMConfig',
                    array(
                        'person_type' => $person_type_for_im
                    )
                );
            }

            // Script para o campo RG na edição de endereço de cobrança
            $rg_field_enabled = get_option('woo_better_calc_enable_rg_field', 'no');
            $person_type_for_rg = get_option('woo_better_calc_person_type_select', 'none');

            if (
                $rg_field_enabled === 'yes' &&
                ($person_type_for_rg === 'physical' || $person_type_for_rg === 'both')
            ) {
                $billing_rg = '';

                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_rg = get_user_meta($user_id, 'billing_rg', true);
                }

                if (empty($billing_rg) && function_exists('WC') && WC()->session) {
                    $billing_rg = WC()->session->get('billing_rg', '');
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-rg-field',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeRGField.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-rg-field',
                    'WooBetterRGData',
                    array(
                        'billing_rg' => sanitize_text_field($billing_rg)
                    )
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-rg-field',
                    'WooBetterRGConfig',
                    array(
                        'person_type' => $person_type_for_rg,
                        'required'    => ('yes' === get_option('woo_better_calc_rg_required', 'no')),
                    )
                );
            }

            // Scripts para campo de bairro
            $neighborhood_enabled = get_option('woo_better_calc_enable_neighborhood_field', 'no');
            
            if ($neighborhood_enabled === 'yes') {
                // Obter dados do usuário para campos de bairro
                $billing_neighborhood = '';
                $shipping_neighborhood = '';
                
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_neighborhood = get_user_meta($user_id, 'billing_neighborhood', true);
                    $shipping_neighborhood = get_user_meta($user_id, 'shipping_neighborhood', true);
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-neighborhood',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeNeighborhood.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-neighborhood',
                    'WooBetterNeighborhoodData',
                    array(
                        'billing_neighborhood' => $billing_neighborhood,
                        'shipping_neighborhood' => $shipping_neighborhood
                    )
                );
            }

            // Scripts para máscara de telefone (DDI + formatação). Sem a option
            // "Telefone com Máscara e DDI" o script também roda, mas num bundle LEVE
            // (só a MÁSCARA BRASILEIRA, sem a lib do intl-tel-input). Nos dois modos
            // "Desabilitar" não há telefone do plugin para formatar.
            $phone_mask_enabled = get_option('woo_better_calc_apply_phone_mask', get_option('woo_better_calc_contact_required', 'no'));

            $phone_mask_script = self::phone_mask_script_for($this->phone_mode(), $phone_mask_enabled);

            if ('' !== $phone_mask_script) {

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-phone-mask',
                    plugin_dir_url(__FILE__) . 'jsCompiled/' . $phone_mask_script . '.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );
                
                // O bundle sem lib não tem CSS (nada de bandeira/DDI para estilizar).
                if ($phone_mask_enabled === 'yes') {
                    wp_enqueue_style(
                        $this->plugin_name . '-edit-address-phone-mask-style',
                        plugin_dir_url(__FILE__) . 'cssCompiled/' . $phone_mask_script . '.COMPILED.css',
                        array(),
                        $this->version,
                        'all'
                    );
                }

                wp_localize_script(
                    $this->plugin_name . '-edit-address-phone-mask',
                    'wc_better_checkout_phone_mask_vars',
                    array(
                        'phoneMaskEnabled' => $phone_mask_enabled === 'yes' ? 'true' : 'false',
                        'showCountryCode' => get_option('woo_better_calc_show_phone_country_code', 'no') === 'yes' ? 'true' : 'false',
                        'validateDdd' => get_option('woo_better_calc_validate_ddd', 'yes') === 'yes' ? 'true' : 'false',
                        'phoneRequired' => get_option('woo_better_calc_contact_required', 'no') === 'yes' ? 'true' : 'false',
                        // Sem essa opção o script não sabe qual campo recebe a máscara
                        // (no modo "Somente Celular" é o `*_cellphone`).
                        'phoneMode' => $this->phone_mode()
                    )
                );
            }

            // Espelho Telefone → Celular (shim) na edição de endereço da conta. No
            // modo "Celular e Fixo" com o "Campo de Celular" DESLIGADO o plugin gera
            // o campo `*_cellphone` ESCONDIDO (ver maybe_add_cellphone_field) para a
            // meta do usuário acompanhar o telefone. Este script mantém o campo hidden
            // espelhado enquanto o cliente edita o telefone (o espelho do servidor em
            // save_edit_address_custom_fields é a rede de segurança).
            $is_cellphone_shim = self::cellphone_mirror_required(
                $this->phone_mode(),
                get_option('woo_better_calc_enable_cellphone_field', 'no'),
                get_option('woo_better_calc_enable_cellphone_shim', 'no')
            );

            if ($is_cellphone_shim) {
                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-cellphone-mirror',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilCheckoutCellphoneMirrorShortcode.COMPILED.js',
                    array(),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-cellphone-mirror',
                    'wc_better_cellphone_mirror_vars',
                    array(
                        'enabled' => true
                    )
                );
            }

            // Scripts para campo de número
            $number_field = get_option('woo_better_calc_number_required', 'no');
            
            if ($number_field === 'yes') {
                // Obter dados do usuário para número
                $billing_number = '';
                $shipping_number = '';
                
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_number = get_user_meta($user_id, 'billing_number', true);
                    $shipping_number = get_user_meta($user_id, 'shipping_number', true);
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-number',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortNumberField.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-number',
                    'wc_better_checkout_shortcode_number_vars',
                    array(
                        'billing_number' => $billing_number,
                        'shipping_number' => $shipping_number,
                        // Opção "Ocultar Checkbox S/N": não injeta o atalho e não
                        // trava o campo quando o valor salvo é "S/N".
                        'hideSnCheckbox' => self::number_hide_sn_checkbox() ? 'true' : 'false'
                    )
                );
            }

            // Scripts para campo de data de nascimento
            $birthdate_enabled = get_option('woo_better_calc_enable_birthdate_field', 'no');
            
            if ($birthdate_enabled === 'yes') {
                // Obter dados do usuário para data de nascimento
                $billing_birthdate = '';
                
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_birthdate = get_user_meta($user_id, 'billing_birthdate', true);
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-birthdate',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeBirthdate.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-birthdate',
                    'WooBetterBirthdateData',
                    array(
                        'billing_birthdate' => $billing_birthdate,
                        'birthdate_required' => get_option('woo_better_calc_birthdate_required', 'yes') === 'yes'
                    )
                );
            }

            // Scripts para campo de gênero
            $gender_enabled = get_option('woo_better_calc_enable_gender_field', 'no');
            
            if ($gender_enabled === 'yes') {
                // Obter dados do usuário para gênero
                $billing_gender = '';
                
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_gender = get_user_meta($user_id, 'billing_gender', true);
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-gender',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilPublicShortcodeGender.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-gender',
                    'WooBetterGenderData',
                    array(
                        'billing_gender' => $billing_gender
                    )
                );
            }

            // Scripts para auto-preenchimento de CEP
            $cep_position = get_option('woo_better_calc_cep_field_position', 'no');
            
            if ($cep_position === 'yes' || self::cep_autofill_enabled()) {
                // Obter dados do usuário
                $billing_number = '';
                $shipping_number = '';
                
                if (is_user_logged_in()) {
                    $user_id = get_current_user_id();
                    $billing_number = get_user_meta($user_id, 'billing_number', true);
                    $shipping_number = get_user_meta($user_id, 'shipping_number', true);
                }

                wp_enqueue_script(
                    $this->plugin_name . '-edit-address-postcode',
                    plugin_dir_url(__FILE__) . 'jsCompiled/WcBetterShippingCalculatorForBrazilCheckoutPostcodeShortcode.COMPILED.js',
                    array('jquery'),
                    $this->version,
                    false
                );

                wp_localize_script(
                    $this->plugin_name . '-edit-address-postcode',
                    'wc_better_checkout_vars_shortcode',
                    array(
                        'ajax_url'             => $this->get_admin_ajax_url(),
                        'fill_checkout_address' => 'yes', // Always enable for edit-address pages
                        'silent_address_fill'   => get_option('woo_better_calc_enable_silent_address_fill', 'no'),
                        'cep_highlight'        => 'no', // Edição de endereço não tem "destaque".
                        'billing_number'       => $billing_number,
                        'shipping_number'      => $shipping_number,
                        'nonce'                => wp_create_nonce('wc_better_insert_address')
                    )
                );
            }
        }

        if (function_exists('is_cart') && is_cart()) {

            wp_enqueue_script(
                $this->plugin_name . '-frontend',
                plugin_dir_url(__FILE__) . "jsCompiled/WcBetterShippingCalculatorForBrazilPublicCEPField.COMPILED.js",
                [ 'jquery', 'wc-cart' ],
                WC_BETTER_SHIPPING_CALCULATOR_FOR_BRAZIL_VERSION,
                true
            );

            wp_localize_script(
                $this->plugin_name . '-frontend',
                'wc_better_shipping_calculator_for_brazil_params',
                [
                    'postcode_placeholder' => esc_attr__('Digite seu CEP', 'woo-better-shipping-calculator-for-brazil'),
                    'postcode_input_type' => 'tel',
                    'selectors' => [
                        'postcode' => '#calc_shipping_postcode',
                    ],
                ]
            );
        }

    }
}
