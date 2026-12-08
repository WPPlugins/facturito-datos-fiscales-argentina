<?php
/**
 * Reglas para elegir el tipo de comprobante (A, B, C, E) y los códigos de ARCA.
 *
 * @package DatosFiscalesARCA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sin dependencias de WordPress: se prueba por separado.
 * Códigos de las tablas de parámetros de WSFEv1 (FEParamGetTiposCbte, FEParamGetTiposDoc,
 * FEParamGetCondicionIvaReceptor). Verificar contra ARCA antes de cada versión.
 */
class DFARCA_Comprobante {

	/** Condición frente al IVA del receptor (campo CondicionIVAReceptorId). */
	const CONDICIONES = array(
		1  => 'IVA Responsable Inscripto',
		4  => 'IVA Sujeto Exento',
		5  => 'Consumidor Final',
		6  => 'Responsable Monotributo',
		7  => 'Sujeto No Categorizado',
		8  => 'Proveedor del Exterior',
		9  => 'Cliente del Exterior',
		10 => 'IVA Liberado – Ley N° 19.640',
		13 => 'Monotributista Social',
		15 => 'IVA No Alcanzado',
		16 => 'Monotributo Trabajador Independiente Promovido',
	);

	/** Condiciones del receptor que reciben factura A de un Responsable Inscripto. */
	const RECIBEN_A = array( 1, 6, 13, 16 );

	/** Condiciones que exigen identificar al receptor con CUIT. */
	const EXIGEN_CUIT = array( 1, 4, 6, 13, 16 );

	const CODIGOS       = array( 'A' => 1, 'B' => 6, 'C' => 11, 'E' => 19 );
	const NOTAS_CREDITO = array( 1 => 3, 6 => 8, 11 => 13, 19 => 21 );

	/**
	 * Tope por defecto para identificar a un consumidor final: ARS 10.000.000 (RG ARCA 5700/2025).
	 * Ajustable en los ajustes; revisar cuando ARCA lo actualice.
	 */
	const TOPE_CF_DEFECTO = 10000000;

	const DOC_CUIT         = 80;
	const DOC_CUIL         = 86;
	const DOC_DNI          = 96;
	const DOC_SIN_IDENTIFICAR = 99;

	/**
	 * Letra del comprobante según quién factura y a quién.
	 *
	 * @param string $emisor   'ri' (Responsable Inscripto), 'monotributo' o 'exento'.
	 * @param int    $receptor Condición frente al IVA del receptor (CONDICIONES).
	 * @return string A, B, C o E.
	 */
	public static function letra( $emisor, $receptor ) {
		if ( 9 === (int) $receptor ) {
			return 'E'; // Exportación (cliente del exterior).
		}
		if ( 'ri' !== $emisor ) {
			return 'C';
		}
		return in_array( (int) $receptor, self::RECIBEN_A, true ) ? 'A' : 'B';
	}

	/**
	 * Código numérico de ARCA para la letra.
	 *
	 * @param string $letra A, B, C o E.
	 * @return int
	 */
	public static function codigo( $letra ) {
		return self::CODIGOS[ $letra ];
	}

	/**
	 * Código de la nota de crédito que anula un comprobante.
	 *
	 * @param int $codigo Código del comprobante original.
	 * @return int|null
	 */
	public static function nota_credito( $codigo ) {
		return self::NOTAS_CREDITO[ (int) $codigo ] ?? null;
	}

	/**
	 * Tipo y número de documento a informar, o un array con la clave error.
	 *
	 * @param int    $receptor Condición frente al IVA.
	 * @param string $id       CUIT/CUIL o DNI tal como lo escribió el cliente (puede venir vacío).
	 * @param float  $total    Total del comprobante.
	 * @param float  $tope     Monto a partir del cual un consumidor final debe identificarse (ajustable; lo fija ARCA).
	 * @return array {doc_tipo, doc_nro} o {error}.
	 */
	public static function documento( $receptor, $id, $total, $tope ) {
		$n = DFARCA_Validador::normalizar( $id );
		if ( 11 === strlen( $n ) ) {
			if ( ! DFARCA_Validador::cuit_valido( $n ) ) {
				return array( 'error' => 'cuit_invalido' );
			}
			return array( 'doc_tipo' => self::DOC_CUIT, 'doc_nro' => $n );
		}
		if ( in_array( (int) $receptor, self::EXIGEN_CUIT, true ) ) {
			return array( 'error' => 'requiere_cuit' );
		}
		if ( '' !== $n ) {
			if ( ! DFARCA_Validador::dni_valido( $n ) ) {
				return array( 'error' => 'dni_invalido' );
			}
			return array( 'doc_tipo' => self::DOC_DNI, 'doc_nro' => ltrim( $n, '0' ) );
		}
		if ( $tope > 0 && $total >= $tope ) {
			return array( 'error' => 'requiere_identificacion' );
		}
		return array( 'doc_tipo' => self::DOC_SIN_IDENTIFICAR, 'doc_nro' => '0' );
	}
}
