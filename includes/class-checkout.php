<?php
/**
 * Campos fiscales en el checkout (bloques y clásico).
 *
 * @package DatosFiscalesARCA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Añade "Quiero factura con mis datos" y los datos fiscales al checkout.
 * Sin la casilla, la venta es a Consumidor Final sin identificar (válido por debajo del tope de ARCA).
 */
class DFARCA_Checkout {

	const NS = 'datos-fiscales-arca';

	/**
	 * True si en esta página se mostraron los campos del checkout clásico.
	 *
	 * @var bool
	 */
	private static $clasico = false;

	/**
	 * Método HTTP de la petición REST en curso (para no validar las actualizaciones parciales del checkout).
	 *
	 * @var string
	 */
	private static $metodo = '';

	/**
	 * Registra los hooks.
	 */
	public static function init() {
		// Checkout de bloques (por defecto desde WooCommerce 8.3).
		add_action( 'woocommerce_init', array( __CLASS__, 'registrar_campos_bloques' ) );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( __CLASS__, 'validar_bloques' ), 10, 3 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'anotar_metodo' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'guardar_bloques' ), 10, 2 );
		foreach ( array_merge( array( 'requiere' ), DFARCA_Datos::CAMPOS ) as $c ) {
			add_filter( 'woocommerce_get_default_value_for_' . self::NS . '/' . $c, array( __CLASS__, 'valor_previo' ), 10, 3 );
		}

		// Checkout clásico ([woocommerce_checkout]).
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'campos_clasico' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validar_clasico' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'guardar_clasico' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'script_clasico' ) );
	}

	/**
	 * Id de un campo en el checkout de bloques.
	 *
	 * @param string $c Campo.
	 * @return string
	 */
	private static function id( $c ) {
		return self::NS . '/' . $c;
	}

	/**
	 * Opciones de condición frente al IVA (value/label).
	 *
	 * @return array
	 */
	public static function opciones_condicion() {
		$o = array();
		foreach ( DFARCA_Datos::EN_CHECKOUT as $c ) {
			$o[] = array(
				'value' => (string) $c,
				'label' => DFARCA_Datos::nombre_condicion( $c ),
			);
		}
		return $o;
	}

	/**
	 * Definición común de los campos.
	 *
	 * @return array
	 */
	public static function definiciones() {
		return array(
			'condicion' => array(
				'label'   => __( 'Condición frente al IVA', 'facturito-datos-fiscales-argentina' ),
				'type'    => 'select',
				'options' => self::opciones_condicion(),
			),
			'documento' => array(
				'label' => __( 'CUIT / CUIL o DNI', 'facturito-datos-fiscales-argentina' ),
				'type'  => 'text',
			),
			'razon'     => array(
				'label' => __( 'Nombre o razón social (como figura en ARCA)', 'facturito-datos-fiscales-argentina' ),
				'type'  => 'text',
			),
		);
	}

	/**
	 * Texto de la casilla, configurable.
	 *
	 * @return string
	 */
	public static function etiqueta_casilla() {
		$t = get_option( 'dfarca_etiqueta_casilla', '' );
		return $t ? $t : __( 'Quiero factura con mis datos (CUIT o DNI)', 'facturito-datos-fiscales-argentina' );
	}

	/**
	 * Total del carrito, para el tope de consumidor final.
	 *
	 * @return float
	 */
	private static function total_carrito() {
		return ( function_exists( 'WC' ) && WC()->cart ) ? (float) WC()->cart->get_total( 'edit' ) : 0.0;
	}

	// ---------------------------------------------------------------- Bloques.

	/**
	 * Condición JSON Schema sobre los campos adicionales del checkout.
	 *
	 * @param array $props    Propiedades que deben cumplirse.
	 * @param array $required Campos que deben existir.
	 * @return array
	 */
	private static function regla( array $props, array $required ) {
		// Los "required" y "type" de cada nivel evitan que la regla se cumpla en vacío
		// cuando el checkout no envía campos adicionales (llegan como lista vacía).
		return array(
			'type'       => 'object',
			'required'   => array( 'checkout' ),
			'properties' => array(
				'checkout' => array(
					'type'       => 'object',
					'required'   => array( 'additional_fields' ),
					'properties' => array(
						'additional_fields' => array(
							'type'       => 'object',
							'properties' => $props,
							'required'   => $required,
						),
					),
				),
			),
		);
	}

	/**
	 * Registra los campos con la Additional Checkout Fields API.
	 */
	public static function registrar_campos_bloques() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::id( 'requiere' ),
				'label'    => self::etiqueta_casilla(),
				'location' => 'order',
				'type'     => 'checkbox',
			)
		);
		$req    = array( self::id( 'requiere' ) => array( 'const' => true ) );
		$marcada = self::regla( $req, array( self::id( 'requiere' ) ) );
		$oculto  = array( 'not' => $marcada );
		// La razón social no se pide a un consumidor final: se usa el nombre de facturación.
		$otras     = array_values( array_diff( array_map( 'strval', DFARCA_Datos::EN_CHECKOUT ), array( '5' ) ) );
		$con_razon = self::regla(
			$req + array( self::id( 'condicion' ) => array( 'enum' => $otras ) ),
			array( self::id( 'requiere' ), self::id( 'condicion' ) )
		);
		foreach ( self::definiciones() as $c => $def ) {
			$campo = array(
				'id'       => self::id( $c ),
				'label'    => $def['label'],
				'location' => 'order',
				'type'     => $def['type'],
				'required' => 'razon' === $c ? $con_razon : $marcada,
				'hidden'   => 'razon' === $c ? array( 'not' => $con_razon ) : $oculto,
			);
			if ( isset( $def['options'] ) ) {
				$campo['options'] = $def['options'];
			}
			if ( 'documento' === $c ) {
				$campo['sanitize_callback'] = function ( $v ) {
					return DFARCA_Validador::normalizar( $v );
				};
			}
			woocommerce_register_additional_checkout_field( $campo );
		}
	}

	/**
	 * Rellena los datos fiscales con los de la última compra del cliente.
	 *
	 * @param mixed  $value  Valor actual.
	 * @param string $group  Grupo.
	 * @param object $object Cliente o pedido.
	 * @return mixed
	 */
	public static function valor_previo( $value, $group = '', $object = null ) {
		if ( null !== $value && '' !== $value ) {
			return $value;
		}
		$previos = DFARCA_Datos::del_cliente( get_current_user_id() );
		if ( ! $previos ) {
			return $value;
		}
		$c = substr( current_filter(), strlen( 'woocommerce_get_default_value_for_' . self::NS . '/' ) );
		if ( 'requiere' === $c ) {
			return false;
		}
		return isset( $previos[ $c ] ) ? (string) $previos[ $c ] : $value;
	}

	/**
	 * Lee los valores del checkout de bloques.
	 *
	 * @param array $fields Campos enviados (id => valor).
	 * @return array|null Datos, o null si no se pidió factura con datos.
	 */
	private static function datos_bloques( array $fields ) {
		if ( empty( $fields[ self::id( 'requiere' ) ] ) ) {
			return null;
		}
		$d = array();
		foreach ( DFARCA_Datos::CAMPOS as $c ) {
			$d[ $c ] = $fields[ self::id( $c ) ] ?? '';
		}
		return $d;
	}

	/**
	 * Valida los datos fiscales en el checkout de bloques.
	 *
	 * @param WP_Error $errors Errores.
	 * @param array    $fields Campos.
	 * @param string   $group  Grupo (no aplica a la ubicación "order").
	 */
	public static function validar_bloques( $errors, $fields, $group = '' ) {
		// WooCommerce también valida en los PUT parciales que manda mientras el cliente escribe: con los datos a medias
		// respondía 400 y, si "Realizar pedido" cancelaba ese PUT, mostraba un error genérico. Se valida solo en el envío final.
		if ( in_array( self::$metodo, array( 'PUT', 'PATCH' ), true ) ) {
			return;
		}
		$d = self::datos_bloques( (array) $fields );
		foreach ( DFARCA_Datos::validar( $d ? DFARCA_Datos::limpiar( $d ) : null, self::total_carrito() ) as $c => $msg ) {
			$errors->add( 'dfarca_' . $c, $msg );
		}
	}

	/**
	 * Copia los valores a las claves propias del pedido.
	 *
	 * @param WC_Order        $order   Pedido.
	 * @param WP_REST_Request $request Petición.
	 */
	public static function guardar_bloques( $order, $request ) {
		$d = self::datos_bloques( (array) $request->get_param( 'additional_fields' ) );
		DFARCA_Datos::guardar( $order, $d ? DFARCA_Datos::limpiar( $d ) : null );
		if ( $d ) {
			// WooCommerce muestra sus propias copias de los campos (pedido, correos, "Mi cuenta"):
			// se reemplazan por los valores normalizados (CUIT con guiones, DNI sin puntos, razón social sin entidades).
			$guardado = DFARCA_Datos::del_pedido( $order );
			foreach ( array( 'documento', 'razon' ) as $c ) {
				$order->update_meta_data( '_wc_other/' . self::id( $c ), (string) $guardado[ $c ] );
			}
		}
	}

	/**
	 * Anota el método de la petición REST.
	 *
	 * @param mixed           $response Respuesta (sin cambios).
	 * @param array           $handler  Manejador.
	 * @param WP_REST_Request $request  Petición.
	 * @return mixed
	 */
	public static function anotar_metodo( $response, $handler, $request ) {
		self::$metodo = $request->get_method();
		return $response;
	}

	// ---------------------------------------------------------------- Clásico.

	/**
	 * Muestra los campos en el checkout clásico.
	 *
	 * @param WC_Checkout $checkout Checkout.
	 */
	public static function campos_clasico( $checkout ) {
		$previos = DFARCA_Datos::del_cliente( get_current_user_id() );
		echo '<div id="dfarca-campos"><h3>' . esc_html__( 'Facturación', 'facturito-datos-fiscales-argentina' ) . '</h3>';
		woocommerce_form_field(
			'dfarca_requiere',
			array(
				'type'  => 'checkbox',
				'label' => self::etiqueta_casilla(),
				'class' => array( 'form-row-wide' ),
			),
			$checkout->get_value( 'dfarca_requiere' )
		);
		echo '<div id="dfarca-detalle">';
		foreach ( self::definiciones() as $c => $def ) {
			$args = array(
				'type'     => $def['type'],
				'label'    => $def['label'],
				'required' => true,
				'class'    => array( 'form-row-wide' ),
			);
			if ( isset( $def['options'] ) ) {
				$args['options'] = wp_list_pluck( $def['options'], 'label', 'value' );
			}
			$valor = $checkout->get_value( 'dfarca_' . $c );
			woocommerce_form_field( 'dfarca_' . $c, $args, $valor ? $valor : ( $previos[ $c ] ?? '' ) );
		}
		echo '</div></div>';
		self::$clasico = true;
	}

	/**
	 * Script que muestra u oculta los datos según la casilla, y la razón social según la condición.
	 * Va en el pie de página: con temas de bloques el contenido se arma antes de registrar los scripts
	 * de WooCommerce, así que no se puede colgar de 'wc-checkout'.
	 */
	public static function script_clasico() {
		if ( ! self::$clasico ) {
			return;
		}
		wp_print_inline_script_tag( "(function(){var c=document.getElementById('dfarca_requiere'),d=document.getElementById('dfarca-detalle'),s=document.getElementById('dfarca_condicion'),r=document.getElementById('dfarca_razon_field');if(!c||!d)return;var t=function(){d.style.display=c.checked?'':'none';if(s&&r){r.style.display=s.value==='5'?'none':'';}};c.addEventListener('change',t);if(s){s.addEventListener('change',t);}t();})();" );
	}

	/**
	 * Datos del checkout clásico, o null si no se pidió factura con datos.
	 *
	 * @return array|null
	 */
	private static function datos_clasico() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce ya verificó el nonce del checkout.
		if ( empty( $_POST['dfarca_requiere'] ) ) {
			return null;
		}
		$d = array();
		foreach ( DFARCA_Datos::CAMPOS as $c ) {
			$d[ $c ] = isset( $_POST[ 'dfarca_' . $c ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'dfarca_' . $c ] ) ) : '';
		}
		// phpcs:enable
		return $d;
	}

	/**
	 * Valida en el checkout clásico.
	 *
	 * @param array    $data   Datos del checkout.
	 * @param WP_Error $errors Errores.
	 */
	public static function validar_clasico( $data, $errors ) {
		$d = self::datos_clasico();
		foreach ( DFARCA_Datos::validar( $d ? DFARCA_Datos::limpiar( $d ) : null, self::total_carrito() ) as $c => $msg ) {
			$errors->add( 'dfarca_' . $c, $msg, array( 'id' => 'dfarca_' . $c ) );
		}
	}

	/**
	 * Guarda en el checkout clásico.
	 *
	 * @param WC_Order $order Pedido.
	 * @param array    $data  Datos del checkout.
	 */
	public static function guardar_clasico( $order, $data ) {
		$d = self::datos_clasico();
		DFARCA_Datos::guardar( $order, $d ? DFARCA_Datos::limpiar( $d ) : null );
	}
}
