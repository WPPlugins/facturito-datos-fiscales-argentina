<?php
/**
 * Validación de identificadores fiscales argentinos (CUIT/CUIL/DNI).
 *
 * @package DatosFiscalesARCA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sin dependencias de WordPress: se prueba por separado.
 */
class DFARCA_Validador {

	const PREFIJOS = array( '20', '23', '24', '25', '26', '27', '30', '33', '34', '50', '51', '55' );
	const PESOS    = array( 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 );

	/**
	 * Deja solo los dígitos (acepta "20-12345678-6", "20.123.456.786", espacios).
	 *
	 * @param string $s Texto.
	 * @return string
	 */
	public static function normalizar( $s ) {
		return preg_replace( '/\D/', '', (string) $s );
	}

	/**
	 * Dígito verificador de los 10 primeros dígitos de un CUIT, o null si no existe (resto 10).
	 *
	 * @param string $diez Diez dígitos.
	 * @return int|null
	 */
	public static function digito( $diez ) {
		$suma = 0;
		foreach ( self::PESOS as $i => $p ) {
			$suma += (int) $diez[ $i ] * $p;
		}
		$dv = 11 - ( $suma % 11 );
		if ( 11 === $dv ) {
			return 0;
		}
		return 10 === $dv ? null : $dv;
	}

	/**
	 * CUIT o CUIL válido: 11 dígitos, prefijo conocido y dígito verificador correcto.
	 *
	 * @param string $s CUIT con o sin guiones.
	 * @return bool
	 */
	public static function cuit_valido( $s ) {
		$c = self::normalizar( $s );
		if ( 11 !== strlen( $c ) || ! in_array( substr( $c, 0, 2 ), self::PREFIJOS, true ) ) {
			return false;
		}
		$dv = self::digito( substr( $c, 0, 10 ) );
		return null !== $dv && (int) $c[10] === $dv;
	}

	/**
	 * DNI: 7 u 8 dígitos, distinto de cero.
	 *
	 * @param string $s DNI.
	 * @return bool
	 */
	public static function dni_valido( $s ) {
		$d = self::normalizar( $s );
		return (bool) preg_match( '/^\d{7,8}$/', $d ) && (int) $d > 0;
	}

	/**
	 * CUIT con formato legible 20-12345678-6.
	 *
	 * @param string $s CUIT.
	 * @return string
	 */
	public static function formatear_cuit( $s ) {
		$c = self::normalizar( $s );
		return 11 === strlen( $c ) ? substr( $c, 0, 2 ) . '-' . substr( $c, 2, 8 ) . '-' . $c[10] : $c;
	}
}
