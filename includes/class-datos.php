<?php
/**
 * Lectura, validación y guardado de los datos fiscales de un pedido.
 *
 * @package DatosFiscalesARCA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Los datos se guardan en el pedido con claves propias, sea cual sea el checkout (bloques o clásico).
 */
class DFARCA_Datos {

	const CAMPOS    = array( 'condicion', 'documento', 'razon' );
	const META      = '_dfarca_';
	const USER_META = 'dfarca_perfil';

	/** Condiciones que se ofrecen en el checkout (las de exportación quedan fuera). */
	const EN_CHECKOUT = array( 5, 1, 6, 13, 16, 4, 15 );

	/**
	 * Condición del emisor (la tienda): 'ri', 'monotributo', 'exento' o '' si no se configuró.
	 *
	 * @return string
	 */
	public static function emisor() {
		$e = get_option( 'dfarca_emisor', '' );
		return in_array( $e, array( 'ri', 'monotributo', 'exento' ), true ) ? $e : '';
	}

	/**
	 * Tope a partir del cual un consumidor final debe identificarse.
	 *
	 * @return float
	 */
	public static function tope() {
		$t = get_option( 'dfarca_tope_cf', '' );
		return '' === $t ? (float) DFARCA_Comprobante::TOPE_CF_DEFECTO : (float) $t;
	}

	/**
	 * Limpia y normaliza los datos capturados.
	 *
	 * @param array $d Datos sin procesar.
	 * @return array
	 */
	public static function limpiar( array $d ) {
		$doc = DFARCA_Validador::normalizar( $d['documento'] ?? '' );
		return array(
			'condicion' => (int) preg_replace( '/\D/', '', (string) ( $d['condicion'] ?? '' ) ),
			'documento' => 11 === strlen( $doc ) ? DFARCA_Validador::formatear_cuit( $doc ) : ltrim( $doc, '0' ),
			// Sin entidades HTML ("&amp;"): el valor va tal cual al CSV; la salida HTML ya se escapa.
			'razon'     => trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( wp_specialchars_decode( sanitize_text_field( (string) ( $d['razon'] ?? '' ) ), ENT_QUOTES ) ) ) ),
		);
	}

	/**
	 * Valida los datos limpios. Devuelve campo => mensaje (vacío si todo está bien).
	 *
	 * @param array|null $d     Datos limpios, o null si el cliente no pidió factura con sus datos.
	 * @param float      $total Total de la compra.
	 * @return array
	 */
	public static function validar( $d, $total ) {
		$tope = self::tope();
		if ( null === $d ) {
			if ( $tope > 0 && $total >= $tope ) {
				return array(
					'documento' => sprintf(
						/* translators: %s: monto del tope. */
						__( 'Para compras de %s o más, ARCA exige identificar al comprador: marca la casilla de factura e ingresa tu DNI o CUIT.', 'facturito-datos-fiscales-argentina' ),
						number_format( $tope, 0, ',', '.' )
					),
				);
			}
			return array();
		}
		$errores = array();
		if ( ! in_array( $d['condicion'], self::EN_CHECKOUT, true ) ) {
			$errores['condicion'] = __( 'Elige tu condición frente al IVA.', 'facturito-datos-fiscales-argentina' );
			return $errores;
		}
		$doc = DFARCA_Comprobante::documento( $d['condicion'], $d['documento'], $total, $tope );
		if ( isset( $doc['error'] ) ) {
			$mensajes = array(
				'cuit_invalido'           => __( 'El CUIT/CUIL no es válido: revisa los 11 números (el último es un dígito verificador).', 'facturito-datos-fiscales-argentina' ),
				'requiere_cuit'           => __( 'Para tu condición frente al IVA hace falta el CUIT (11 números).', 'facturito-datos-fiscales-argentina' ),
				'dni_invalido'            => __( 'El DNI debe tener 7 u 8 números.', 'facturito-datos-fiscales-argentina' ),
				'requiere_identificacion' => __( 'Ingresa tu DNI o CUIT.', 'facturito-datos-fiscales-argentina' ),
			);
			$errores['documento'] = $mensajes[ $doc['error'] ] ?? __( 'Revisa el documento.', 'facturito-datos-fiscales-argentina' );
		} elseif ( '' === $d['documento'] ) {
			$errores['documento'] = __( 'Ingresa tu DNI o CUIT.', 'facturito-datos-fiscales-argentina' );
		}
		if ( 5 !== $d['condicion'] && '' === $d['razon'] ) {
			$errores['razon'] = __( 'Ingresa el nombre o la razón social como figura en ARCA.', 'facturito-datos-fiscales-argentina' );
		}
		return $errores;
	}

	/**
	 * Guarda los datos en el pedido (sin llamar a save()).
	 *
	 * @param WC_Order   $order Pedido.
	 * @param array|null $d     Datos limpios, o null si el cliente no pidió factura con sus datos.
	 */
	public static function guardar( $order, $d ) {
		$order->update_meta_data( self::META . 'requiere', $d ? 'yes' : 'no' );
		if ( ! $d ) {
			return;
		}
		foreach ( self::CAMPOS as $c ) {
			$order->update_meta_data( self::META . $c, (string) $d[ $c ] );
		}
		$user_id = $order->get_customer_id();
		if ( $user_id ) {
			update_user_meta( $user_id, self::USER_META, $d );
		}
	}

	/**
	 * Datos fiscales del pedido. Si el cliente no los dio, es consumidor final sin identificar.
	 *
	 * @param WC_Order $order Pedido.
	 * @return array|null {requiere, condicion, documento, razon}, o null si el pedido no pasó por el plugin.
	 */
	public static function del_pedido( $order ) {
		if ( ! $order ) {
			return null;
		}
		$req = $order->get_meta( self::META . 'requiere' );
		if ( '' === $req ) {
			return null;
		}
		if ( 'yes' !== $req ) {
			return array(
				'requiere'  => false,
				'condicion' => 5,
				'documento' => '',
				'razon'     => '',
			);
		}
		return array(
			'requiere'  => true,
			'condicion' => (int) $order->get_meta( self::META . 'condicion' ),
			'documento' => (string) $order->get_meta( self::META . 'documento' ),
			'razon'     => (string) $order->get_meta( self::META . 'razon' ),
		);
	}

	/**
	 * Qué comprobante corresponde al pedido según la condición de la tienda y del cliente.
	 *
	 * @param WC_Order $order Pedido.
	 * @return array|null {letra, codigo, doc_tipo, doc_nro} o null si falta configurar la tienda o no hay datos.
	 */
	public static function comprobante( $order ) {
		$d      = self::del_pedido( $order );
		$emisor = self::emisor();
		if ( ! $d || ! $emisor ) {
			return null;
		}
		$letra = DFARCA_Comprobante::letra( $emisor, $d['condicion'] );
		$doc   = DFARCA_Comprobante::documento( $d['condicion'], $d['documento'], (float) $order->get_total(), 0 );
		return array(
			'letra'    => $letra,
			'codigo'   => DFARCA_Comprobante::codigo( $letra ),
			'doc_tipo' => $doc['doc_tipo'] ?? null,
			'doc_nro'  => $doc['doc_nro'] ?? '',
		);
	}

	/**
	 * True si el pedido se hizo con el checkout de bloques: WooCommerce ya muestra esos campos
	 * en el pedido, los correos y "Mi cuenta", así que no hay que repetirlos.
	 *
	 * @param WC_Order $order Pedido.
	 * @return bool
	 */
	public static function mostrado_por_woo( $order ) {
		return '' !== (string) $order->get_meta( '_wc_other/datos-fiscales-arca/requiere' );
	}

	/**
	 * Datos guardados del cliente (de su última compra con factura).
	 *
	 * @param int $user_id Usuario.
	 * @return array
	 */
	public static function del_cliente( $user_id ) {
		$d = $user_id ? get_user_meta( $user_id, self::USER_META, true ) : array();
		return is_array( $d ) ? $d : array();
	}

	/**
	 * Nombre legible de una condición frente al IVA.
	 *
	 * @param int $c Código ARCA.
	 * @return string
	 */
	public static function nombre_condicion( $c ) {
		return DFARCA_Comprobante::CONDICIONES[ (int) $c ] ?? '';
	}

	/**
	 * HTML con los datos fiscales, para el pedido, el correo y "Mi cuenta".
	 *
	 * @param array $d Datos del pedido.
	 * @return string
	 */
	public static function html( array $d ) {
		if ( empty( $d['requiere'] ) ) {
			$filas = array( __( 'Condición frente al IVA', 'facturito-datos-fiscales-argentina' ) => __( 'Consumidor Final (sin identificar)', 'facturito-datos-fiscales-argentina' ) );
		} else {
			$filas = array(
				__( 'Condición frente al IVA', 'facturito-datos-fiscales-argentina' ) => self::nombre_condicion( $d['condicion'] ),
				__( 'CUIT / DNI', 'facturito-datos-fiscales-argentina' )              => $d['documento'],
			);
			if ( '' !== $d['razon'] ) {
				$filas[ __( 'Razón social', 'facturito-datos-fiscales-argentina' ) ] = $d['razon'];
			}
		}
		$out = '<table class="dfarca-datos" cellspacing="0" cellpadding="4">';
		foreach ( $filas as $k => $v ) {
			$out .= '<tr><th style="text-align:left">' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		return $out . '</table>';
	}
}
