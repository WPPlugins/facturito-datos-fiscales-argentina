<?php
/**
 * Administración: datos y comprobante sugerido en el pedido, columna, exportación CSV y ajustes.
 *
 * @package DatosFiscalesARCA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pantallas de administración y visualización en correos / "Mi cuenta".
 */
class DFARCA_Admin {

	/**
	 * Registra los hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );

		// Columna "Factura" en el listado de pedidos (HPOS y tabla clásica).
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columna' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'celda' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columna' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'celda' ), 10, 2 );

		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_dfarca_exportar', array( __CLASS__, 'exportar' ) );
		add_action( 'admin_notices', array( __CLASS__, 'aviso_configurar' ) );

		// Cliente: correo, página de gracias y "Mi cuenta".
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'en_correo' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_customer_details', array( __CLASS__, 'en_detalle' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'en_detalle' ), 20 ); // Confirmación de pedido en temas de bloques.
	}

	/**
	 * Aviso discreto, solo en la página de pedidos, mientras la tienda no indique su condición frente al IVA.
	 */
	public static function aviso_configurar() {
		$pantalla = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( DFARCA_Datos::emisor() || ! $pantalla || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! in_array( $pantalla->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Facturito: indica la condición frente al IVA de tu tienda para ver qué factura corresponde a cada pedido.', 'facturito-datos-fiscales-argentina' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=dfarca' ) ) . '">' . esc_html__( 'Configurar', 'facturito-datos-fiscales-argentina' ) . '</a></p></div>';
	}

	/**
	 * Caja con los datos fiscales en la pantalla del pedido.
	 */
	public static function meta_box() {
		$pantalla = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'dfarca', __( 'Datos fiscales (ARCA)', 'facturito-datos-fiscales-argentina' ), array( __CLASS__, 'caja' ), $pantalla, 'side', 'high' );
	}

	/**
	 * Texto corto del comprobante sugerido ("Factura B · DNI 12345678").
	 *
	 * @param array $cbte Resultado de DFARCA_Datos::comprobante().
	 * @return string
	 */
	public static function texto_comprobante( array $cbte ) {
		$docs = array(
			DFARCA_Comprobante::DOC_CUIT              => 'CUIT',
			DFARCA_Comprobante::DOC_CUIL              => 'CUIL',
			DFARCA_Comprobante::DOC_DNI               => 'DNI',
			DFARCA_Comprobante::DOC_SIN_IDENTIFICAR   => __( 'sin identificar', 'facturito-datos-fiscales-argentina' ),
		);
		$doc = $docs[ $cbte['doc_tipo'] ] ?? '';
		if ( DFARCA_Comprobante::DOC_SIN_IDENTIFICAR !== $cbte['doc_tipo'] ) {
			$doc .= ' ' . $cbte['doc_nro'];
		}
		/* translators: 1: letra del comprobante (A, B, C, E), 2: documento del receptor. */
		return sprintf( __( 'Factura %1$s · %2$s', 'facturito-datos-fiscales-argentina' ), $cbte['letra'], $doc );
	}

	/**
	 * Contenido de la caja.
	 *
	 * @param WP_Post|WC_Order $obj Pedido o post.
	 */
	public static function caja( $obj ) {
		$order = $obj instanceof WC_Order ? $obj : wc_get_order( $obj->ID );
		$d     = DFARCA_Datos::del_pedido( $order );
		if ( ! $d ) {
			echo '<p>' . esc_html__( 'Pedido anterior al plugin: sin datos fiscales.', 'facturito-datos-fiscales-argentina' ) . '</p>';
			return;
		}
		echo wp_kses_post( DFARCA_Datos::html( $d ) );
		$cbte = DFARCA_Datos::comprobante( $order );
		if ( $cbte ) {
			/* translators: %s: comprobante sugerido, p. ej. "Factura B · DNI 12345678". */
			echo '<p><strong>' . esc_html( sprintf( __( 'Corresponde: %s', 'facturito-datos-fiscales-argentina' ), self::texto_comprobante( $cbte ) ) ) . '</strong></p>';
		} else {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=dfarca' ) ) . '">' . esc_html__( 'Indica la condición de tu tienda para ver qué factura corresponde.', 'facturito-datos-fiscales-argentina' ) . '</a></p>';
		}
		do_action( 'dfarca_caja_pedido', $order, $d ); // Punto de extensión (p. ej., emitir en la versión Pro).
	}

	/**
	 * Añade la columna.
	 *
	 * @param array $cols Columnas.
	 * @return array
	 */
	public static function columna( $cols ) {
		$nuevas = array();
		foreach ( $cols as $k => $v ) {
			$nuevas[ $k ] = $v;
			if ( 'order_status' === $k ) {
				$nuevas['dfarca'] = __( 'Factura', 'facturito-datos-fiscales-argentina' );
			}
		}
		if ( ! isset( $nuevas['dfarca'] ) ) {
			$nuevas['dfarca'] = __( 'Factura', 'facturito-datos-fiscales-argentina' );
		}
		return $nuevas;
	}

	/**
	 * Celda de la columna.
	 *
	 * @param string       $col   Columna.
	 * @param int|WC_Order $order Pedido o id.
	 */
	public static function celda( $col, $order ) {
		if ( 'dfarca' !== $col ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		$cbte  = DFARCA_Datos::comprobante( $order );
		echo $cbte ? esc_html( self::texto_comprobante( $cbte ) ) : '<span aria-hidden="true">—</span>';
	}

	/**
	 * Submenú en WooCommerce.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Facturito – Datos fiscales', 'facturito-datos-fiscales-argentina' ), __( 'Facturito – Datos fiscales', 'facturito-datos-fiscales-argentina' ), 'manage_woocommerce', 'dfarca', array( __CLASS__, 'pagina' ) );
	}

	/**
	 * Página de ajustes y exportación.
	 */
	public static function pagina() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( isset( $_POST['dfarca_guardar'] ) && check_admin_referer( 'dfarca_ajustes' ) ) {
			$emisor = sanitize_key( wp_unslash( $_POST['dfarca_emisor'] ?? '' ) );
			update_option( 'dfarca_emisor', in_array( $emisor, array( 'ri', 'monotributo', 'exento' ), true ) ? $emisor : '' );
			$tope = preg_replace( '/[^\d]/', '', sanitize_text_field( wp_unslash( $_POST['dfarca_tope_cf'] ?? '' ) ) );
			update_option( 'dfarca_tope_cf', $tope );
			update_option( 'dfarca_etiqueta_casilla', sanitize_text_field( wp_unslash( $_POST['dfarca_etiqueta_casilla'] ?? '' ) ) );
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Ajustes guardados.', 'facturito-datos-fiscales-argentina' ) . '</p></div>';
		}
		$desde   = gmdate( 'Y-m-01' );
		$hasta   = gmdate( 'Y-m-d' );
		$emisor  = DFARCA_Datos::emisor();
		$emisores = array(
			''            => __( 'Elige una opción', 'facturito-datos-fiscales-argentina' ),
			'ri'          => __( 'Responsable Inscripto (emite A y B)', 'facturito-datos-fiscales-argentina' ),
			'monotributo' => __( 'Monotributista (emite C)', 'facturito-datos-fiscales-argentina' ),
			'exento'      => __( 'IVA Sujeto Exento (emite C)', 'facturito-datos-fiscales-argentina' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Facturito – Datos fiscales', 'facturito-datos-fiscales-argentina' ); ?></h1>

			<h2><?php esc_html_e( 'Ajustes', 'facturito-datos-fiscales-argentina' ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'dfarca_ajustes' ); ?>
				<table class="form-table">
					<tr>
						<th><label for="dfarca_emisor"><?php esc_html_e( 'Condición frente al IVA de tu tienda', 'facturito-datos-fiscales-argentina' ); ?></label></th>
						<td><select id="dfarca_emisor" name="dfarca_emisor">
							<?php foreach ( $emisores as $v => $t ) : ?>
								<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $emisor, $v ); ?>><?php echo esc_html( $t ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th><label for="dfarca_tope_cf"><?php esc_html_e( 'Tope para identificar a un consumidor final (ARS)', 'facturito-datos-fiscales-argentina' ); ?></label></th>
						<td><input class="regular-text" id="dfarca_tope_cf" name="dfarca_tope_cf" inputmode="numeric" value="<?php echo esc_attr( get_option( 'dfarca_tope_cf', '' ) ); ?>" placeholder="<?php echo esc_attr( DFARCA_Comprobante::TOPE_CF_DEFECTO ); ?>">
						<p class="description"><?php esc_html_e( 'Desde este monto, el checkout pide DNI o CUIT. Vacío = valor vigente según el plugin; 0 = nunca exigir.', 'facturito-datos-fiscales-argentina' ); ?></p></td>
					</tr>
					<tr>
						<th><label for="dfarca_etiqueta_casilla"><?php esc_html_e( 'Texto de la casilla', 'facturito-datos-fiscales-argentina' ); ?></label></th>
						<td><input class="regular-text" id="dfarca_etiqueta_casilla" name="dfarca_etiqueta_casilla" value="<?php echo esc_attr( get_option( 'dfarca_etiqueta_casilla', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Quiero factura con mis datos (CUIT o DNI)', 'facturito-datos-fiscales-argentina' ); ?>"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Guardar ajustes', 'facturito-datos-fiscales-argentina' ), 'primary', 'dfarca_guardar' ); ?>
			</form>

			<h2><?php esc_html_e( 'Exportar pedidos para facturar', 'facturito-datos-fiscales-argentina' ); ?></h2>
			<p><?php esc_html_e( 'Descarga un CSV con cada pedido del período, el comprobante que corresponde (A, B o C), los datos del cliente y los importes, para cargarlos en tu sistema de facturación.', 'facturito-datos-fiscales-argentina' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="dfarca_exportar">
				<?php wp_nonce_field( 'dfarca_exportar' ); ?>
				<label><?php esc_html_e( 'Desde', 'facturito-datos-fiscales-argentina' ); ?> <input type="date" name="desde" value="<?php echo esc_attr( $desde ); ?>"></label>
				<label><?php esc_html_e( 'Hasta', 'facturito-datos-fiscales-argentina' ); ?> <input type="date" name="hasta" value="<?php echo esc_attr( $hasta ); ?>"></label>
				<?php submit_button( __( 'Descargar CSV', 'facturito-datos-fiscales-argentina' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php do_action( 'dfarca_pagina_ajustes' ); ?>
		</div>
		<?php
	}

	/**
	 * Genera el CSV de pedidos del período.
	 */
	public static function exportar() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso.', 'facturito-datos-fiscales-argentina' ) );
		}
		check_admin_referer( 'dfarca_exportar' );
		$desde = sanitize_text_field( wp_unslash( $_POST['desde'] ?? '' ) );
		$hasta = sanitize_text_field( wp_unslash( $_POST['hasta'] ?? '' ) );
		$ids   = wc_get_orders(
			array(
				'limit'        => -1,
				'return'       => 'ids',
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
				'date_created' => $desde . '...' . $hasta,
			)
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=pedidos-arca-' . $desde . '_' . $hasta . '.csv' );
		$out = fopen( 'php://output', 'w' );
		echo "\xEF\xBB\xBF"; // phpcs:ignore WordPress.Security.EscapeOutput -- BOM para que Excel lea los acentos.
		fputcsv( $out, array( 'pedido', 'fecha', 'estado', 'comprobante', 'codigo_arca', 'condicion_iva', 'doc_tipo', 'doc_nro', 'razon_social', 'domicilio', 'provincia', 'email', 'subtotal', 'impuestos', 'envio', 'total', 'moneda', 'metodo_pago' ), ',', '"', '' );
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			$d = DFARCA_Datos::del_pedido( $o );
			if ( ! $d ) {
				continue;
			}
			$cbte  = DFARCA_Datos::comprobante( $o );
			$razon = '' !== $d['razon'] ? $d['razon'] : trim( $o->get_billing_company() ? $o->get_billing_company() : $o->get_formatted_billing_full_name() );
			fputcsv(
				$out,
				array(
					$o->get_order_number(),
					$o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d H:i' ) : '',
					$o->get_status(),
					$cbte ? $cbte['letra'] : '',
					$cbte ? $cbte['codigo'] : '',
					DFARCA_Datos::nombre_condicion( $d['condicion'] ),
					$cbte ? $cbte['doc_tipo'] : '',
					$cbte ? $cbte['doc_nro'] : '',
					self::celda_csv( $razon ),
					self::celda_csv( implode( ', ', array_filter( array( trim( $o->get_billing_address_1() . ' ' . $o->get_billing_address_2() ), $o->get_billing_city() ) ) ) ),
					$o->get_billing_state(),
					self::celda_csv( $o->get_billing_email() ),
					wc_format_decimal( $o->get_subtotal(), 2 ),
					wc_format_decimal( $o->get_total_tax(), 2 ),
					wc_format_decimal( $o->get_shipping_total(), 2 ),
					wc_format_decimal( $o->get_total(), 2 ),
					$o->get_currency(),
					self::celda_csv( $o->get_payment_method_title() ),
				),
				',',
				'"',
				''
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Texto libre para el CSV: si empieza con =, +, -, @, tabulador o retorno, Excel lo trataría como fórmula;
	 * se antepone un apóstrofo para que se vea como texto (inyección de fórmulas en CSV).
	 *
	 * @param mixed $valor Valor de la celda.
	 * @return string
	 */
	public static function celda_csv( $valor ) {
		$valor = (string) $valor;
		return ( '' !== $valor && false !== strpos( "=+-@\t\r", $valor[0] ) ) ? "'" . $valor : $valor;
	}

	/**
	 * Datos fiscales en los correos del pedido (solo si el cliente los dio).
	 *
	 * @param WC_Order $order         Pedido.
	 * @param bool     $sent_to_admin Si va al administrador.
	 */
	public static function en_correo( $order, $sent_to_admin ) {
		$d = DFARCA_Datos::mostrado_por_woo( $order ) ? null : DFARCA_Datos::del_pedido( $order );
		if ( $d && $d['requiere'] ) {
			echo '<h2>' . esc_html__( 'Datos para tu factura', 'facturito-datos-fiscales-argentina' ) . '</h2>' . wp_kses_post( DFARCA_Datos::html( $d ) );
		}
	}

	/**
	 * Datos fiscales en la página de gracias y en "Mi cuenta".
	 *
	 * @param WC_Order $order Pedido.
	 */
	public static function en_detalle( $order ) {
		static $mostrados = array();
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order || isset( $mostrados[ $order->get_id() ] ) ) {
			return; // En temas clásicos se ejecutan las dos acciones: mostrar una sola vez.
		}
		$mostrados[ $order->get_id() ] = true;
		$d = DFARCA_Datos::mostrado_por_woo( $order ) ? null : DFARCA_Datos::del_pedido( $order );
		if ( $d && $d['requiere'] ) {
			echo '<section class="dfarca"><h2>' . esc_html__( 'Datos para tu factura', 'facturito-datos-fiscales-argentina' ) . '</h2>' . wp_kses_post( DFARCA_Datos::html( $d ) ) . '</section>';
		}
	}
}
