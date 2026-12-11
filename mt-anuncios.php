<?php
/**
 * Plugin Name:       MT Anuncios
 * Plugin URI:        https://github.com/MasterTutoriales/mt-plugins
 * Description:       Coloca anuncios de Google AdSense en cada entrada (antes del texto, en uno o dos puntos del texto, al final, un bloque Multiplex después del artículo, un anuncio fijo en la barra lateral y una barra fija en la parte inferior), de forma automática o con shortcodes, siempre con etiqueta, con espacio reservado y activación diferida. Permite elegir qué usuarios reciben anuncios y sirve el archivo ads.txt.
 * Version:           2.7.0
 * Author:            Angel I. Matos Rivas
 * Author URI:        https://mastertutoriales.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        false
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Text Domain:       mt-anuncios
 *
 * SPDX-FileCopyrightText: 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * MT Anuncios - Anuncios de Google AdSense y archivo ads.txt para MasterTutoriales
 * Copyright (C) 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'MT_Anuncios' ) ) :

	final class MT_Anuncios {

		const OPCION   = 'mt_anuncios';
		const META_OFF = '_mt_anuncios_off';
		const VERSION  = '2.7.0';

		/** Clave del público «visitantes sin sesión iniciada» (no es un rol de WordPress). */
		const VISITANTE = 'mt_visitante';

		/** Shortcode de cada posición. */
		const SHORTCODES = array(
			1 => 'mt_anuncio_antes',
			2 => 'mt_anuncio_medio',
			3 => 'mt_anuncio_final',
			4 => 'mt_anuncio_lateral',
			5 => 'mt_anuncio_multiplex',
			6 => 'mt_anuncio_medio_2',
		);

		/** Clase CSS de cada posición. */
		const CLASES = array(
			1 => 'antes',
			2 => 'medio',
			3 => 'final',
			4 => 'lateral',
			5 => 'multiplex',
			6 => 'medio-2',
			7 => 'fijo',
		);

		/** Nombre de cada posición en el marcador de vista previa. */
		const NOMBRES = array(
			1 => 'Anuncio 1 (antes del texto)',
			2 => 'Anuncio 2 (dentro del texto)',
			3 => 'Anuncio 3 (al final del texto)',
			4 => 'Anuncio lateral 300×600',
			5 => 'Multiplex (después del artículo)',
			6 => 'Anuncio 2b (segundo dentro del texto)',
			7 => 'Anuncio fijo inferior',
		);

		/** Ancho mínimo de pantalla (px) para el anuncio de la barra lateral. */
		const LATERAL_DESDE = 782;

		/**
		 * Tamaños de la barra fija inferior: AdSense «Display» adaptable con el tamaño fijado por CSS
		 * (así nunca supera la altura elegida). Escritorio desde LATERAL_DESDE.
		 */
		const FIJO_ESCRITORIO = array( 728, 90 );

		/** @var MT_Anuncios|null */
		private static $instancia = null;

		/** @var array|null */
		private $opciones = null;

		/** @var bool */
		private $hay_anuncios = false;

		/** @var array<int,bool> Posiciones ya colocadas con shortcode en esta página. */
		private $usados = array();

		/** @var bool|null */
		private $recibe = null;

		public static function iniciar() {
			if ( null === self::$instancia ) {
				self::$instancia = new self();
			}
			return self::$instancia;
		}

		private function __construct() {
			add_action( 'admin_menu', array( $this, 'menu' ) );
			add_action( 'admin_init', array( $this, 'registrar_ajustes' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'enlace_ajustes' ) );
			add_action( 'add_meta_boxes', array( $this, 'caja_meta' ) );
			add_action( 'save_post', array( $this, 'guardar_meta' ) );
			add_action( 'init', array( $this, 'servir_ads_txt' ), 0 );

			// Prioridad 18: después de bloques, párrafos y shortcodes; antes de los botones de compartir de Jetpack (19).
			add_filter( 'the_content', array( $this, 'insertar' ), 18 );
			// Prioridad 25: el Multiplex va después del texto y de los botones de compartir de Jetpack.
			add_filter( 'the_content', array( $this, 'insertar_multiplex' ), 25 );
			add_action( 'wp_head', array( $this, 'estilos' ), 20 );
			// Prioridad 19: la barra fija inferior se imprime antes del script (20).
			add_action( 'wp_footer', array( $this, 'barra_fija' ), 19 );
			add_action( 'wp_footer', array( $this, 'script' ), 20 );
			add_filter( 'wp_resource_hints', array( $this, 'pistas' ), 10, 2 );

			foreach ( self::SHORTCODES as $numero => $etiqueta_sc ) {
				add_shortcode(
					$etiqueta_sc,
					function () use ( $numero ) {
						return $this->shortcode( $numero );
					}
				);
			}
		}

		/* ---------------------------------------------------------------------
		 * Opciones
		 * ------------------------------------------------------------------- */

		public static function predeterminadas() {
			return array(
				'activo'             => 0,
				'editor'             => '',
				'cargar_script'      => 1,
				'etiqueta'           => 'Anuncios',
				'p1_activo'          => 1,
				'p1_bloque'          => '',
				'p2_activo'          => 1,
				'p2_bloque'          => '',
				'p2_porcentaje'      => 25,
				'p3_activo'          => 1,
				'p3_bloque'          => '',
				'p4_bloque'          => '',
				'p5_activo'          => 1,
				'p5_bloque'          => '',
				'p6_activo'          => 0,
				'p6_bloque'          => '',
				'p6_porcentaje'      => 60,
				'p7_activo'          => 0,
				'p7_bloque'          => '',
				'p7_alto_movil'      => 50,
				'p7_portada'         => 1,
				'p7_escritorio'      => 1,
				'min_palabras'       => 150,
				'min_palabras_medio' => 400,
				'min_palabras_medio2' => 1000, // phpcs:ignore WordPress.Arrays.MultipleStatementAlignment -- clave más larga que las demás.
				'corto_posicion'     => 'final',
				'distancia'          => 120,
				'alto_movil'         => 280,
				'alto_escritorio'    => 250,
				'tipos'              => array( 'post' ),
				'excluir_ids'        => '',
				'excluir_categorias' => array(),
				'shortcodes'         => 0,
				'portada'            => 1,
				'roles'              => array( self::VISITANTE, 'subscriber' ),
				'marcador'           => 1,
				'ads_txt_activo'     => 1,
				'ads_txt'            => '',
				'borrar_datos'       => 0,
			);
		}

		public static function etiquetas_permitidas() {
			// Google solo admite estas dos etiquetas sobre sus anuncios.
			return array( 'Anuncios', 'Enlaces patrocinados' );
		}

		private function opciones() {
			if ( null === $this->opciones ) {
				$guardadas = get_option( self::OPCION, array() );
				$guardadas = is_array( $guardadas ) ? $guardadas : array();

				// Ajustes de la versión 1: «ocultar_admin» desactivado significaba que los administradores veían anuncios reales.
				if ( ! isset( $guardadas['roles'] ) && isset( $guardadas['ocultar_admin'] ) && empty( $guardadas['ocultar_admin'] ) ) {
					$guardadas['roles'] = array_merge( self::predeterminadas()['roles'], array( 'administrator' ) );
				}
				unset( $guardadas['ocultar_admin'] );

				$this->opciones = wp_parse_args( $guardadas, self::predeterminadas() );
				$this->opciones['roles'] = is_array( $this->opciones['roles'] ) ? $this->opciones['roles'] : array();
			}
			return $this->opciones;
		}

		public function sanear( $entrada ) {
			$pre     = self::predeterminadas();
			$entrada = is_array( $entrada ) ? $entrada : array();
			$salida  = array();

			foreach ( array( 'activo', 'cargar_script', 'p1_activo', 'p2_activo', 'p3_activo', 'p5_activo', 'p6_activo', 'p7_activo', 'p7_portada', 'p7_escritorio', 'shortcodes', 'marcador', 'portada', 'ads_txt_activo', 'borrar_datos' ) as $clave ) {
				$salida[ $clave ] = empty( $entrada[ $clave ] ) ? 0 : 1;
			}

			$editor           = isset( $entrada['editor'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $entrada['editor'] ) ) ) ) : '';
			$salida['editor'] = '';
			if ( preg_match( '/^(?:ca-)?pub-(\d{10,20})$/', $editor, $m ) ) {
				$salida['editor'] = 'ca-pub-' . $m[1];
			} elseif ( '' !== $editor ) {
				add_settings_error( self::OPCION, 'editor', 'El ID de editor no es válido. Debe tener la forma ca-pub-1234567890123456.' );
			}

			foreach ( array( 'p1_bloque', 'p2_bloque', 'p3_bloque', 'p4_bloque', 'p5_bloque', 'p6_bloque', 'p7_bloque' ) as $clave ) {
				$valor            = isset( $entrada[ $clave ] ) ? preg_replace( '/\D+/', '', (string) wp_unslash( $entrada[ $clave ] ) ) : '';
				$salida[ $clave ] = substr( $valor, 0, 20 );
			}

			$etiqueta           = isset( $entrada['etiqueta'] ) ? sanitize_text_field( wp_unslash( $entrada['etiqueta'] ) ) : '';
			$salida['etiqueta'] = in_array( $etiqueta, self::etiquetas_permitidas(), true ) ? $etiqueta : $pre['etiqueta'];

			$rangos = array(
				'p2_porcentaje'       => array( 10, 80 ),
				'p6_porcentaje'       => array( 10, 80 ),
				'min_palabras'        => array( 0, 2000 ),
				'min_palabras_medio'  => array( 0, 5000 ),
				'min_palabras_medio2' => array( 0, 10000 ),
				'distancia'           => array( 50, 1000 ),
				'alto_movil'          => array( 0, 600 ),
				'alto_escritorio'     => array( 0, 600 ),
			);
			foreach ( $rangos as $clave => $rango ) {
				$valor            = isset( $entrada[ $clave ] ) ? (int) $entrada[ $clave ] : $pre[ $clave ];
				$salida[ $clave ] = max( $rango[0], min( $rango[1], $valor ) );
			}

			$salida['corto_posicion'] = ( isset( $entrada['corto_posicion'] ) && 'antes' === $entrada['corto_posicion'] ) ? 'antes' : 'final';

			// Barra fija en el móvil: 320×50 o 320×100 (como máximo el 15 % de una pantalla de 667 px).
			$salida['p7_alto_movil'] = ( isset( $entrada['p7_alto_movil'] ) && 100 === (int) $entrada['p7_alto_movil'] ) ? 100 : 50;

			$tipos_validos   = array_keys( $this->tipos_disponibles() );
			$tipos           = isset( $entrada['tipos'] ) && is_array( $entrada['tipos'] ) ? array_map( 'sanitize_key', $entrada['tipos'] ) : array();
			$salida['tipos'] = array_values( array_intersect( $tipos, $tipos_validos ) );

			$ids                   = isset( $entrada['excluir_ids'] ) ? (string) wp_unslash( $entrada['excluir_ids'] ) : '';
			$ids                   = array_filter( array_map( 'absint', preg_split( '/[\s,;]+/', $ids ) ) );
			$salida['excluir_ids'] = implode( ', ', array_unique( $ids ) );

			$cats                         = isset( $entrada['excluir_categorias'] ) && is_array( $entrada['excluir_categorias'] ) ? $entrada['excluir_categorias'] : array();
			$salida['excluir_categorias'] = array_values( array_filter( array_map( 'absint', $cats ) ) );

			$publicos        = array_keys( self::publicos() );
			$roles           = isset( $entrada['roles'] ) && is_array( $entrada['roles'] ) ? array_map( 'sanitize_key', wp_unslash( $entrada['roles'] ) ) : array();
			$salida['roles'] = array_values( array_intersect( $publicos, $roles ) );

			$ads               = isset( $entrada['ads_txt'] ) ? (string) wp_unslash( $entrada['ads_txt'] ) : '';
			$ads               = str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( $ads ) );
			$ads               = implode( "\n", array_map( 'rtrim', explode( "\n", $ads ) ) );
			$salida['ads_txt'] = substr( trim( $ads ), 0, 20000 );

			$this->opciones = null;
			return $salida;
		}

		/**
		 * Públicos que se pueden elegir: visitantes sin sesión y cada rol del sitio.
		 *
		 * @return array<string,string> clave => nombre visible
		 */
		public static function publicos() {
			$lista = array( self::VISITANTE => 'Visitantes (sin sesión iniciada)' );
			foreach ( wp_roles()->get_names() as $rol => $nombre ) {
				$lista[ sanitize_key( $rol ) ] = translate_user_role( $nombre );
			}
			return $lista;
		}

		/**
		 * ¿El usuario actual recibe anuncios reales?
		 * Con sesión iniciada, todos sus roles deben estar marcados. Sin rol en este sitio cuenta como visitante.
		 */
		private function recibe_anuncios() {
			if ( null !== $this->recibe ) {
				return $this->recibe;
			}
			$permitidos = (array) $this->opciones()['roles'];
			$roles      = is_user_logged_in() ? (array) wp_get_current_user()->roles : array();

			if ( empty( $roles ) ) {
				$this->recibe = in_array( self::VISITANTE, $permitidos, true );
			} else {
				$this->recibe = array() === array_diff( $roles, $permitidos );
			}
			return $this->recibe;
		}

		private function tipos_disponibles() {
			$tipos = get_post_types( array( 'public' => true ), 'objects' );
			unset( $tipos['attachment'] );
			$lista = array();
			foreach ( $tipos as $tipo ) {
				$lista[ $tipo->name ] = $tipo->labels->name;
			}
			return $lista;
		}

		/* ---------------------------------------------------------------------
		 * Inserción en el contenido
		 * ------------------------------------------------------------------- */

		/**
		 * ¿Se muestran anuncios en esta página?
		 *
		 * @param bool $fuera Llamada desde fuera del contenido (barra lateral): se usa la entrada de la página.
		 */
		private function aplica( $fuera = false ) {
			$o = $this->opciones();

			if ( empty( $o['activo'] ) || '' === $o['editor'] || empty( $o['tipos'] ) ) {
				return false;
			}
			if ( is_admin() || is_feed() || is_embed() || wp_is_json_request() ) {
				return false;
			}
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return false;
			}
			if ( function_exists( 'amp_is_request' ) && amp_is_request() ) {
				return false;
			}
			// Extractos y metadatos de la cabecera: nunca llevan anuncios.
			if ( doing_filter( 'get_the_excerpt' ) || doing_action( 'wp_head' ) ) {
				return false;
			}
			if ( ! is_singular( $o['tipos'] ) ) {
				return false;
			}

			if ( $fuera ) {
				$id = (int) get_queried_object_id();
				if ( ! $id ) {
					return false;
				}
			} else {
				if ( ! is_main_query() ) {
					return false;
				}
				$id = get_the_ID();
				if ( ! $id || (int) get_queried_object_id() !== (int) $id ) {
					return false;
				}
			}
			if ( post_password_required( $id ) ) {
				return false;
			}
			if ( get_post_meta( $id, self::META_OFF, true ) ) {
				return false;
			}

			$excluidos = array_filter( array_map( 'absint', explode( ',', (string) $o['excluir_ids'] ) ) );
			if ( in_array( (int) $id, $excluidos, true ) ) {
				return false;
			}
			if ( ! empty( $o['excluir_categorias'] ) && has_category( $o['excluir_categorias'], $id ) ) {
				return false;
			}

			/**
			 * Permite desactivar los anuncios por código en casos concretos.
			 *
			 * @param bool $mostrar Si se muestran los anuncios.
			 * @param int  $id      ID de la entrada.
			 */
			return (bool) apply_filters( 'mt_anuncios_mostrar', true, $id );
		}

		/**
		 * ¿Es la portada? (inicio o lista de entradas, nunca una entrada o página concreta)
		 */
		private function es_portada() {
			return ( is_front_page() || is_home() ) && ! is_singular();
		}

		/**
		 * Reglas de la portada: anuncios solo con shortcodes de la plantilla y con la opción activada.
		 */
		private function aplica_portada() {
			$o = $this->opciones();
			if ( empty( $o['activo'] ) || '' === $o['editor'] || empty( $o['shortcodes'] ) || empty( $o['portada'] ) ) {
				return false;
			}
			if ( is_admin() || is_feed() || is_embed() || wp_is_json_request() ) {
				return false;
			}
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return false;
			}
			if ( function_exists( 'amp_is_request' ) && amp_is_request() ) {
				return false;
			}
			if ( doing_action( 'wp_head' ) || ! $this->es_portada() ) {
				return false;
			}
			// Mismo filtro que en las entradas; el ID 0 indica la portada.
			return (bool) apply_filters( 'mt_anuncios_mostrar', true, 0 );
		}

		public function insertar( $contenido ) {
			if ( ! is_string( $contenido ) || '' === trim( $contenido ) || ! $this->aplica() ) {
				return $contenido;
			}

			$o        = $this->opciones();
			$palabras = self::contar_html( $contenido );

			if ( $palabras < (int) $o['min_palabras'] ) {
				return $contenido;
			}

			$corto = $palabras < (int) $o['min_palabras_medio'];
			// Una posición ya colocada con su shortcode no se inserta otra vez.
			$p1    = ! empty( $o['p1_activo'] ) && '' !== $o['p1_bloque'] && empty( $this->usados[1] );
			$p2    = ! empty( $o['p2_activo'] ) && '' !== $o['p2_bloque'] && empty( $this->usados[2] ) && ! $corto;
			$p3    = ! empty( $o['p3_activo'] ) && '' !== $o['p3_bloque'] && empty( $this->usados[3] );
			$p6    = ! empty( $o['p6_activo'] ) && '' !== $o['p6_bloque'] && empty( $this->usados[6] ) && $palabras >= (int) $o['min_palabras_medio2'];

			// Entradas cortas: un solo anuncio.
			if ( $corto && $p1 && $p3 ) {
				if ( 'antes' === $o['corto_posicion'] ) {
					$p3 = false;
				} else {
					$p1 = false;
				}
			}

			// Anuncios dentro del texto: posiciones calculadas sobre el texto original, separadas entre sí
			// por la distancia mínima, e insertadas de la última a la primera para no mover los bytes.
			$medios = array();
			$evitar = array();
			if ( $p2 ) {
				$hueco = self::hueco_medio( $contenido, (int) $o['p2_porcentaje'], (int) $o['distancia'] );
				if ( null !== $hueco ) {
					$medios[ $hueco['byte'] ] = 2;
					$evitar[]                 = $hueco['palabras'];
				}
			}
			if ( $p6 ) {
				$hueco = self::hueco_medio( $contenido, (int) $o['p6_porcentaje'], (int) $o['distancia'], $evitar );
				if ( null !== $hueco ) {
					$medios[ $hueco['byte'] ] = 6;
				}
			}
			krsort( $medios );
			foreach ( $medios as $posicion => $numero_medio ) {
				$contenido = substr( $contenido, 0, $posicion ) . $this->html_anuncio( $numero_medio ) . substr( $contenido, $posicion );
			}
			if ( $p1 ) {
				$contenido = $this->html_anuncio( 1 ) . $contenido;
			}
			if ( $p3 ) {
				$contenido .= $this->html_anuncio( 3 );
			}

			return $contenido;
		}

		/**
		 * Bloque Multiplex después del artículo (posición 5), con las mismas reglas que los demás.
		 */
		public function insertar_multiplex( $contenido ) {
			if ( ! is_string( $contenido ) || '' === trim( $contenido ) || ! $this->aplica() ) {
				return $contenido;
			}
			$o = $this->opciones();
			if ( empty( $o['p5_activo'] ) || '' === $o['p5_bloque'] || ! empty( $this->usados[5] ) ) {
				return $contenido;
			}
			if ( self::contar_html( $contenido ) < (int) $o['min_palabras'] ) {
				return $contenido;
			}
			return $contenido . $this->html_anuncio( 5 );
		}

		/**
		 * Shortcodes [mt_anuncio_antes], [mt_anuncio_medio], [mt_anuncio_final], [mt_anuncio_multiplex] y [mt_anuncio_lateral].
		 * Siguen las mismas reglas que los anuncios automáticos (tipos de contenido, exclusiones,
		 * casilla de la entrada y públicos), salvo el mínimo de palabras. Cada uno, una vez por página.
		 */
		public function shortcode( $numero ) {
			$o = $this->opciones();
			if ( 4 === $numero ) {
				return $this->shortcode_lateral();
			}
			if ( empty( $o['shortcodes'] ) || '' === $o[ 'p' . $numero . '_bloque' ] || ! empty( $this->usados[ $numero ] ) ) {
				return '';
			}
			// Portada: solo shortcodes puestos en la plantilla de inicio, nunca dentro de una entrada (el Multiplex, nunca).
			if ( $this->es_portada() ) {
				if ( 5 === $numero ) {
					return '';
				}
				if ( doing_filter( 'the_content' ) || doing_filter( 'get_the_excerpt' ) || ! $this->aplica_portada() ) {
					return '';
				}
				$this->usados[ $numero ] = true;
				return $this->html_anuncio( $numero, 'portada' );
			}
			if ( ! doing_filter( 'the_content' ) || ! $this->aplica() ) {
				return '';
			}
			$this->usados[ $numero ] = true;
			return $this->html_anuncio( $numero );
		}

		/**
		 * [mt_anuncio_lateral]: anuncio fijo de 300×600 para la barra lateral de las entradas.
		 * Se pone en la plantilla o parte de plantilla de la barra lateral (no dentro del texto).
		 * Funciona aunque los demás shortcodes estén desactivados. Solo en pantallas de escritorio.
		 */
		private function shortcode_lateral() {
			$o = $this->opciones();
			if ( '' === $o['p4_bloque'] || ! empty( $this->usados[4] ) ) {
				return '';
			}
			if ( doing_filter( 'the_content' ) || doing_filter( 'get_the_excerpt' ) || ! $this->aplica( true ) ) {
				return '';
			}
			$this->usados[4] = true;
			return $this->html_anuncio( 4 );
		}

		/**
		 * Cuenta las palabras visibles de un fragmento HTML.
		 * Las etiquetas se cambian por espacios para no pegar palabras de elementos contiguos.
		 */
		public static function contar_html( $html ) {
			$html = preg_replace( '@<(script|style)\b[^>]*>.*?</\1>@si', ' ', (string) $html );
			$html = preg_replace( '/<[^>]*>/', ' ', (string) $html );
			return self::contar( $html );
		}

		/**
		 * Cuenta palabras de forma segura con UTF-8.
		 */
		public static function contar( $texto ) {
			$texto = html_entity_decode( (string) $texto, ENT_QUOTES, 'UTF-8' );
			$n     = @preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’_-]*/u', $texto ); // phpcs:ignore
			if ( false === $n ) {
				$n = str_word_count( $texto );
			}
			return (int) $n;
		}

		/**
		 * Devuelve los elementos HTML de primer nivel con su posición en bytes.
		 * No modifica el HTML. Si la estructura no es fiable, devuelve una lista vacía.
		 *
		 * @return array<int,array{nombre:string,clase:string,ini:int,fin:int}>
		 */
		public static function elementos_superiores( $html ) {
			$vacios = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
			$patron = '~<!--.*?-->|<(/?)([a-zA-Z][a-zA-Z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~s';

			if ( ! preg_match_all( $patron, $html, $coincidencias, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				return array();
			}

			$profundidad = 0;
			$elementos   = array();
			$actual      = null;
			$crudo       = null; // Dentro de <script> o <style>.

			foreach ( $coincidencias as $c ) {
				if ( ! isset( $c[2] ) || '' === $c[2][0] ) {
					continue; // Comentario.
				}
				$cierre = ( '/' === $c[1][0] );
				$nombre = strtolower( $c[2][0] );
				$attrs  = isset( $c[3] ) ? $c[3][0] : '';
				$ini    = $c[0][1];
				$fin    = $ini + strlen( $c[0][0] );

				if ( null !== $crudo ) {
					if ( ! ( $cierre && $nombre === $crudo ) ) {
						continue;
					}
					$crudo = null;
				}

				if ( ! $cierre ) {
					$autocierre = in_array( $nombre, $vacios, true ) || '/' === substr( rtrim( $attrs ), -1 );

					if ( 0 === $profundidad ) {
						$clase = '';
						if ( preg_match( '~\bclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $attrs, $cl ) ) {
							$clase = isset( $cl[2] ) && '' !== $cl[2] ? $cl[2] : $cl[1];
						}
						$actual = array(
							'nombre' => $nombre,
							'clase'  => $clase,
							'ini'    => $ini,
							'fin'    => $fin,
						);
						if ( $autocierre ) {
							$elementos[] = $actual;
							$actual      = null;
						}
					}
					if ( $autocierre ) {
						continue;
					}
					++$profundidad;
					if ( 'script' === $nombre || 'style' === $nombre ) {
						$crudo = $nombre;
					}
				} else {
					if ( in_array( $nombre, $vacios, true ) ) {
						continue;
					}
					if ( $profundidad > 0 ) {
						--$profundidad;
						if ( 0 === $profundidad && null !== $actual ) {
							$actual['fin'] = $fin;
							$elementos[]   = $actual;
							$actual        = null;
						}
					}
				}
			}

			// Etiquetas sin cerrar: la estructura no es fiable.
			if ( 0 !== $profundidad || null !== $crudo ) {
				return array();
			}

			return $elementos;
		}

		/**
		 * Busca la posición (en bytes) donde colocar el anuncio intermedio.
		 *
		 * Reglas:
		 * - Solo después de un párrafo con texto.
		 * - El elemento siguiente debe ser otro párrafo o un título (nunca listas,
		 *   tablas, imágenes, botones, formularios o vídeos: riesgo de clics accidentales).
		 * - Al menos $distancia palabras desde el inicio y hasta el final.
		 * - Al menos $distancia palabras desde cada posición de $evitar (otro anuncio dentro del texto).
		 * - Entre las posiciones válidas, la más cercana al porcentaje pedido.
		 *
		 * @param int[] $evitar Posiciones (en palabras desde el inicio) de otros anuncios dentro del texto.
		 * @return array{byte:int,palabras:int}|null
		 */
		public static function hueco_medio( $html, $porcentaje, $distancia, $evitar = array() ) {
			$elementos = self::elementos_superiores( $html );
			$n         = count( $elementos );
			if ( $n < 3 ) {
				return null;
			}

			$palabras = array();
			$total    = 0;
			foreach ( $elementos as $i => $el ) {
				$fragmento      = substr( $html, $el['ini'], $el['fin'] - $el['ini'] );
				$palabras[ $i ] = self::contar_html( $fragmento );
				$total         += $palabras[ $i ];
			}
			if ( $total < 2 * $distancia ) {
				return null;
			}

			$objetivo   = max( $total * $porcentaje / 100, $distancia );
			$permitidos = array( 'p', 'h2', 'h3', 'h4', 'h5', 'h6' );
			$mejor      = null;
			$mejor_dif  = null;
			$acumulado  = 0;

			for ( $i = 0; $i < $n - 1; $i++ ) {
				$acumulado += $palabras[ $i ];

				if ( 'p' !== $elementos[ $i ]['nombre'] || $palabras[ $i ] < 1 ) {
					continue;
				}
				if ( ! in_array( $elementos[ $i + 1 ]['nombre'], $permitidos, true ) ) {
					continue;
				}
				if ( $acumulado < $distancia || ( $total - $acumulado ) < $distancia ) {
					continue;
				}
				foreach ( $evitar as $otra ) {
					if ( abs( $acumulado - (int) $otra ) < $distancia ) {
						continue 2;
					}
				}

				$dif = abs( $acumulado - $objetivo );
				if ( null === $mejor_dif || $dif < $mejor_dif ) {
					$mejor_dif = $dif;
					$mejor     = array(
						'byte'     => $elementos[ $i ]['fin'],
						'palabras' => $acumulado,
					);
				}
			}

			return $mejor;
		}

		/**
		 * Compatibilidad con versiones anteriores: solo la posición en bytes.
		 *
		 * @return int|null
		 */
		public static function posicion_media( $html, $porcentaje, $distancia ) {
			$hueco = self::hueco_medio( $html, $porcentaje, $distancia );
			return null === $hueco ? null : $hueco['byte'];
		}

		private function html_anuncio( $numero, $contexto = '' ) {
			$o        = $this->opciones();
			$clase    = self::CLASES[ $numero ] . ( 'portada' === $contexto ? ' mt-anuncio--portada' : '' );
			$etiqueta = in_array( $o['etiqueta'], self::etiquetas_permitidas(), true ) ? $o['etiqueta'] : 'Anuncios';

			// Quien no recibe anuncios ve, con sesión iniciada, un marcador (si está activado) o nada.
			if ( ! $this->recibe_anuncios() ) {
				if ( empty( $o['marcador'] ) || ! is_user_logged_in() ) {
					return '';
				}
				return sprintf(
					'<div class="mt-anuncio mt-anuncio--%1$s mt-anuncio--previa"><span class="mt-anuncio__etiqueta">%2$s</span><span class="mt-anuncio__previa">%3$s</span></div>',
					esc_attr( $clase ),
					esc_html( $etiqueta ),
					esc_html( self::NOMBRES[ $numero ] . ' · vista previa (tu usuario no recibe anuncios)' )
				);
			}

			$this->hay_anuncios = true;

			if ( 4 === $numero ) {
				// Tamaño fijo: Google solo admite anuncios fijos (sticky) de hasta 300 px de ancho.
				$formato = ' style="display:inline-block;width:300px;height:600px"';
			} elseif ( 5 === $numero ) {
				$formato = ' style="display:block" data-ad-format="autorelaxed"';
			} else {
				// En la portada el anuncio no se ensancha a toda la pantalla del móvil: se queda dentro de su recuadro.
				// (En Safari de iPhone el ensanchado se recalculaba al mostrarse u ocultarse la barra de direcciones.)
				$ancho   = 'portada' === $contexto ? 'false' : 'true';
				$formato = ' style="display:block" data-ad-format="auto" data-full-width-responsive="' . $ancho . '"';
			}

			return sprintf(
				'<div class="mt-anuncio mt-anuncio--%1$s"><span class="mt-anuncio__etiqueta">%2$s</span><ins class="mt-anuncio__ins"%3$s data-ad-client="%4$s" data-ad-slot="%5$s"%6$s></ins></div>',
				esc_attr( $clase ),
				esc_html( $etiqueta ),
				$formato,
				esc_attr( $o['editor'] ),
				esc_attr( $o[ 'p' . $numero . '_bloque' ] ),
				( 1 === $numero && 'portada' !== $contexto ) ? ' data-mt-inmediato="1"' : ''
			);
		}

		/* ---------------------------------------------------------------------
		 * Barra fija inferior (posición 7)
		 * ------------------------------------------------------------------- */

		/**
		 * ¿Se muestra la barra fija en esta página?
		 * Entradas: mismas reglas que los demás anuncios (tipos, exclusiones, casilla de la entrada).
		 * Portada: solo con su propia casilla.
		 */
		private function aplica_fijo() {
			$o = $this->opciones();
			if ( empty( $o['activo'] ) || '' === $o['editor'] || empty( $o['p7_activo'] ) || '' === $o['p7_bloque'] ) {
				return false;
			}
			if ( $this->es_portada() ) {
				if ( empty( $o['p7_portada'] ) || is_admin() || is_feed() || is_embed() || wp_is_json_request() ) {
					return false;
				}
				if ( function_exists( 'amp_is_request' ) && amp_is_request() ) {
					return false;
				}
				return (bool) apply_filters( 'mt_anuncios_mostrar', true, 0 );
			}
			return $this->aplica( true );
		}

		/**
		 * Imprime la barra fija inferior, oculta: el script la muestra después del primer desplazamiento.
		 * Sin marcador de vista previa: taparía la pantalla de quien gestiona el sitio.
		 */
		public function barra_fija() {
			if ( ! $this->aplica_fijo() || ! $this->recibe_anuncios() ) {
				return;
			}
			$o        = $this->opciones();
			$etiqueta = in_array( $o['etiqueta'], self::etiquetas_permitidas(), true ) ? $o['etiqueta'] : 'Anuncios';

			$this->hay_anuncios = true;

			printf(
				'<div id="mt-anuncio-fijo" class="mt-anuncio-fijo" hidden><button type="button" class="mt-anuncio-fijo__cerrar" aria-label="Cerrar el anuncio">&times;</button><span class="mt-anuncio__etiqueta">%1$s</span><ins class="mt-anuncio__ins mt-anuncio-fijo__ins" data-mt-fijo="1" data-ad-client="%2$s" data-ad-slot="%3$s"></ins></div>' . "\n",
				esc_html( $etiqueta ),
				esc_attr( $o['editor'] ),
				esc_attr( $o['p7_bloque'] )
			);
		}

		/* ---------------------------------------------------------------------
		 * Estilos, script y pistas de conexión
		 * ------------------------------------------------------------------- */

		private function pagina_candidata() {
			$o = $this->opciones();
			if ( empty( $o['activo'] ) || '' === $o['editor'] || is_admin() ) {
				return false;
			}
			if ( ! empty( $o['tipos'] ) && is_singular( $o['tipos'] ) ) {
				return true;
			}
			if ( ! $this->es_portada() ) {
				return false;
			}
			return ( ! empty( $o['shortcodes'] ) && ! empty( $o['portada'] ) ) || ( ! empty( $o['p7_activo'] ) && ! empty( $o['p7_portada'] ) );
		}

		public function estilos() {
			if ( ! $this->pagina_candidata() ) {
				return;
			}
			$o     = $this->opciones();
			$movil = (int) $o['alto_movil'];
			$esc   = (int) $o['alto_escritorio'];

			$css  = '.mt-anuncio{clear:both;box-sizing:border-box;margin:2rem auto;padding:.5rem .5rem .75rem;max-width:100%;text-align:center;background:#f0f0f0;border-radius:6px;min-height:' . $movil . 'px}';
			$css .= '.mt-anuncio--antes{margin-top:0}';
			$css .= '.mt-anuncio--portada{margin:2.5rem auto;max-width:var(--wp--style--global--wide-size,1200px)}';
			$css .= '@media (prefers-color-scheme:dark){html:not(.mt-claro) .mt-anuncio{background:#1e1e1e}}';
			$css .= 'html.mt-oscuro .mt-anuncio{background:#1e1e1e}';
			$css .= '.mt-anuncio__etiqueta{display:block;margin:0 0 .4rem;font-size:.7rem;line-height:1.4;letter-spacing:.08em;text-transform:uppercase;opacity:.7}';
			$css .= '.mt-anuncio--previa{display:flex;flex-direction:column;align-items:center;justify-content:center;border:1px dashed currentColor;opacity:.6;font-size:.85rem}';
			$css .= '@media (min-width:782px){.mt-anuncio{min-height:' . $esc . 'px}}';
			// Barra lateral: 300×600 + etiqueta, solo en escritorio (oculto no se activa: el script espera a que sea visible).
			$css .= '.mt-anuncio.mt-anuncio--lateral{display:none;width:300px;max-width:100%;margin:0 auto 2rem;padding:.5rem 0 0;min-height:630px;overflow:hidden}';
			$css .= '@media (min-width:' . self::LATERAL_DESDE . 'px){.mt-anuncio.mt-anuncio--lateral{display:block}.mt-anuncio.mt-anuncio--lateral.mt-anuncio--previa{display:flex}}';
			$css .= '.mt-anuncio--multiplex{margin-top:2.5rem}';
			// Portada en el móvil: sin margen lateral, para que el anuncio tenga todo el ancho del recuadro.
			$css .= '@media (max-width:' . ( self::LATERAL_DESDE - 1 ) . 'px){.mt-anuncio--portada{padding-left:0;padding-right:0}}';
			$css .= '@media print{.mt-anuncio{display:none!important}}';

			// Barra fija inferior: 320×50 o 320×100 en el móvil, 728×90 en el escritorio (o nada en el escritorio).
			if ( ! empty( $o['p7_activo'] ) && '' !== $o['p7_bloque'] ) {
				$alto = 100 === (int) $o['p7_alto_movil'] ? 100 : 50;
				$css .= '.mt-anuncio-fijo{position:fixed;left:0;right:0;bottom:0;z-index:9990;box-sizing:border-box;padding:2px 0 calc(4px + env(safe-area-inset-bottom,0px));text-align:center;background:#f0f0f0;box-shadow:0 -2px 8px rgba(0,0,0,.18)}';
				$css .= '.mt-anuncio-fijo[hidden]{display:none}';
				$css .= '@media (prefers-color-scheme:dark){html:not(.mt-claro) .mt-anuncio-fijo{background:#1e1e1e}}';
				$css .= 'html.mt-oscuro .mt-anuncio-fijo{background:#1e1e1e}';
				$css .= '.mt-anuncio-fijo .mt-anuncio__etiqueta{margin:0 0 2px;font-size:.6rem}';
				$css .= '.mt-anuncio-fijo__ins{display:inline-block;width:320px;max-width:100%;height:' . $alto . 'px}';
				$css .= '.mt-anuncio-fijo__cerrar{position:absolute;right:8px;top:-26px;width:40px;height:26px;margin:0;padding:0;border:0;border-radius:8px 8px 0 0;background:inherit;color:inherit;font:400 22px/26px sans-serif;cursor:pointer;box-shadow:0 -2px 6px rgba(0,0,0,.12)}';
				$css .= '.mt-anuncio-fijo__cerrar:focus-visible{outline:2px solid currentColor;outline-offset:-4px}';
				if ( ! empty( $o['p7_escritorio'] ) ) {
					$css .= '@media (min-width:' . self::LATERAL_DESDE . 'px){.mt-anuncio-fijo__ins{width:' . (int) self::FIJO_ESCRITORIO[0] . 'px;height:' . (int) self::FIJO_ESCRITORIO[1] . 'px}}';
				} else {
					$css .= '@media (min-width:' . self::LATERAL_DESDE . 'px){.mt-anuncio-fijo{display:none!important}}';
				}
				// Con la barra visible, el final de la página y los botones flotantes suben por encima de ella.
				$css .= 'html.mt-fijo-visible body{padding-bottom:var(--mt-fijo-h,0px)}';
				$css .= 'html.mt-fijo-visible .jetpack-subscribe-floating-button{bottom:calc(var(--mt-fijo-h,0px) + 16px)!important}';
				$css .= 'html.mt-fijo-visible .asw-menu-btn{--asw-bottom:calc(var(--mt-fijo-h,0px) + 16px)!important;bottom:calc(var(--mt-fijo-h,0px) + 16px)!important}';
				$css .= '@media print{.mt-anuncio-fijo{display:none!important}}';
			}

			echo '<style id="mt-anuncios-css">' . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		public function script() {
			if ( ! $this->hay_anuncios ) {
				return;
			}
			$o   = $this->opciones();
			$cfg = array(
				'cliente' => $o['editor'],
				'cargar'  => ! empty( $o['cargar_script'] ),
			);
			?>
<script id="mt-anuncios-js">
(function(){
	var cfg=<?php echo wp_json_encode( $cfg ); ?>,d=document,w=window;
	function cargarScript(){
		if(!cfg.cargar||d.querySelector('script[src*="adsbygoogle.js"]')){return;}
		var s=d.createElement('script');
		s.async=true;s.crossOrigin='anonymous';
		s.src='https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client='+encodeURIComponent(cfg.cliente);
		d.head.appendChild(s);
	}
	function vigilar(ins){
		if(!('MutationObserver' in w)){return;}
		var mo=new MutationObserver(function(){
			var estado=ins.getAttribute('data-ad-status');
			if(estado==='unfilled'){if(ins.mtCerrar){ins.mtCerrar();}else{ins.parentNode.style.display='none';}mo.disconnect();}
			else if(estado==='filled'){mo.disconnect();}
		});
		mo.observe(ins,{attributes:true,attributeFilter:['data-ad-status']});
	}
	function activar(ins){
		if(ins.getAttribute('data-mt-activo')){return;}
		ins.setAttribute('data-mt-activo','1');
		ins.className+=' adsbygoogle';
		vigilar(ins);
		try{(w.adsbygoogle=w.adsbygoogle||[]).push({});}catch(e){}
	}
	// Barra fija inferior: aparece después del primer desplazamiento, se puede cerrar (hasta que se cierra el navegador)
	// y desaparece si Google no tiene anuncio. Mientras está visible, la página deja sitio debajo para no tapar nada.
	function fijo(){
		var b=d.getElementById('mt-anuncio-fijo');
		if(!b){return;}
		try{if(w.sessionStorage.getItem('mt-fijo-cerrado')){b.parentNode.removeChild(b);return;}}catch(e){}
		var ins=b.querySelector('ins'),raiz=d.documentElement,hecho=false;
		function medir(){raiz.style.setProperty('--mt-fijo-h',b.offsetHeight+'px');}
		function cerrar(){
			w.removeEventListener('resize',medir);
			if(b.parentNode){b.parentNode.removeChild(b);}
			raiz.classList.remove('mt-fijo-visible');
			raiz.style.removeProperty('--mt-fijo-h');
		}
		function mostrar(){
			if(hecho){return;}
			hecho=true;
			w.removeEventListener('scroll',alDesplazar);
			b.hidden=false;
			// Oculto por CSS (escritorio desactivado): no se carga nada.
			if(!ins.getClientRects().length){cerrar();return;}
			raiz.classList.add('mt-fijo-visible');
			medir();
			w.addEventListener('resize',medir);
			ins.mtCerrar=cerrar;
			cargarScript();
			activar(ins);
		}
		function alDesplazar(){if((w.pageYOffset||raiz.scrollTop||0)>200){mostrar();}}
		b.querySelector('.mt-anuncio-fijo__cerrar').addEventListener('click',function(){
			try{w.sessionStorage.setItem('mt-fijo-cerrado','1');}catch(e){}
			cerrar();
		});
		w.addEventListener('scroll',alDesplazar,{passive:true});
		alDesplazar();
	}
	function iniciar(){
		fijo();
		// Solo los anuncios visibles (el lateral está oculto en el móvil): si no hay ninguno, ni siquiera se carga AdSense.
		var lista=Array.prototype.filter.call(d.querySelectorAll('ins.mt-anuncio__ins'),function(ins){return ins.getClientRects().length>0;});
		if(!lista.length){return;}
		cargarScript();
		var io=('IntersectionObserver' in w)?new IntersectionObserver(function(entradas){
			entradas.forEach(function(e){if(e.isIntersecting){io.unobserve(e.target);activar(e.target);}});
		},{rootMargin:'400px 0px'}):null;
		lista.forEach(function(ins){
			if(!io||ins.getAttribute('data-mt-inmediato')){activar(ins);}else{io.observe(ins);}
		});
	}
	if(d.readyState==='loading'){d.addEventListener('DOMContentLoaded',iniciar);}else{iniciar();}
})();
</script>
			<?php
		}

		public function pistas( $urls, $tipo ) {
			if ( 'preconnect' === $tipo && $this->pagina_candidata() ) {
				$urls[] = 'https://pagead2.googlesyndication.com';
			}
			return $urls;
		}

		/* ---------------------------------------------------------------------
		 * Casilla por entrada
		 * ------------------------------------------------------------------- */

		public function caja_meta() {
			$o = $this->opciones();
			foreach ( (array) $o['tipos'] as $tipo ) {
				add_meta_box( 'mt-anuncios', 'MT Anuncios', array( $this, 'pintar_caja_meta' ), $tipo, 'side', 'default' );
			}
		}

		public function pintar_caja_meta( $post ) {
			wp_nonce_field( 'mt_anuncios_meta', 'mt_anuncios_nonce' );
			$off = (bool) get_post_meta( $post->ID, self::META_OFF, true );
			echo '<label><input type="checkbox" name="mt_anuncios_off" value="1" ' . checked( $off, true, false ) . '> No mostrar anuncios de MT Anuncios aquí</label>';
		}

		public function guardar_meta( $post_id ) {
			if ( ! isset( $_POST['mt_anuncios_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['mt_anuncios_nonce'] ) ), 'mt_anuncios_meta' ) ) {
				return;
			}
			if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
				return;
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			if ( ! empty( $_POST['mt_anuncios_off'] ) ) {
				update_post_meta( $post_id, self::META_OFF, 1 );
			} else {
				delete_post_meta( $post_id, self::META_OFF );
			}
		}

		/* ---------------------------------------------------------------------
		 * ads.txt
		 * --------------------------------------------------------------------- */

		/** Identificador de Google en ads.txt (TAG-ID de AdSense). */
		const GOOGLE_TAG = 'f08c47fec0942fa0';

		/** Línea de AdSense generada con el ID de editor. */
		private function linea_adsense() {
			$o = $this->opciones();
			if ( '' === $o['editor'] ) {
				return '';
			}
			return 'google.com, ' . substr( $o['editor'], 3 ) . ', DIRECT, ' . self::GOOGLE_TAG;
		}

		/** Contenido de /ads.txt: el texto guardado y, si falta, la línea de AdSense al principio. */
		public function contenido_ads_txt() {
			$o      = $this->opciones();
			$texto  = (string) $o['ads_txt'];
			$lineas = '' === $texto ? array() : explode( "\n", $texto );
			$google = $this->linea_adsense();
			if ( '' !== $google ) {
				$pub   = substr( $o['editor'], 3 );
				$tiene = false;
				foreach ( $lineas as $linea ) {
					if ( false !== stripos( $linea, 'google.com' ) && false !== stripos( $linea, $pub ) ) {
						$tiene = true;
						break;
					}
				}
				if ( ! $tiene ) {
					array_unshift( $lineas, $google );
				}
			}
			return implode( "\n", $lineas ) . "\n";
		}

		/** Sirve /ads.txt. No hace nada mientras Ads.txt Manager esté activo. */
		public function servir_ads_txt() {
			if ( ( function_exists( 'AdsTxt\display_ads_txt' ) || function_exists( 'tenup_display_ads_txt' ) ) ) {
				return;
			}
			$o = $this->opciones();
			if ( empty( $o['ads_txt_activo'] ) ) {
				return;
			}
			$ruta = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
			$ruta = (string) strtok( $ruta, '?' );
			if ( '/ads.txt' !== $ruta ) {
				return;
			}
			$contenido = $this->contenido_ads_txt();
			if ( "\n" === $contenido ) {
				return; // Sin contenido: respuesta 404 normal.
			}
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
				exit;
			}
			echo $contenido; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		/** Avisos sencillos de formato para la pantalla de ajustes. */
		private function avisos_ads_txt() {
			$avisos = array();
			foreach ( explode( "\n", $this->contenido_ads_txt() ) as $n => $linea ) {
				$linea = trim( (string) preg_replace( '/#.*$/', '', $linea ) );
				if ( '' === $linea ) {
					continue;
				}
				if ( preg_match( '/^(contact|ownerdomain|managerdomain|subdomain|inventorypartnerdomain)\s*=\s*\S+/i', $linea ) ) {
					continue;
				}
				$campos = array_map( 'trim', explode( ',', $linea ) );
				if ( count( $campos ) < 3 || ! in_array( strtoupper( $campos[2] ), array( 'DIRECT', 'RESELLER' ), true ) ) {
					$avisos[] = sprintf( 'La línea %d no parece válida: %s', $n + 1, $linea );
				}
			}
			return $avisos;
		}

		/* ---------------------------------------------------------------------
		 * Pantalla de ajustes
		 * ------------------------------------------------------------------- */

		public function menu() {
			add_options_page( 'MT Anuncios', 'MT Anuncios', 'manage_options', 'mt-anuncios', array( $this, 'pagina' ) );
		}

		public function registrar_ajustes() {
			register_setting(
				'mt_anuncios_grupo',
				self::OPCION,
				array(
					'type'              => 'array',
					'sanitize_callback' => array( $this, 'sanear' ),
					'default'           => self::predeterminadas(),
				)
			);
		}

		public function enlace_ajustes( $enlaces ) {
			array_unshift( $enlaces, '<a href="' . esc_url( admin_url( 'options-general.php?page=mt-anuncios' ) ) . '">Ajustes</a>' );
			return $enlaces;
		}

		private function campo_casilla( $clave, $texto ) {
			$o = $this->opciones();
			printf(
				'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
				esc_attr( self::OPCION ),
				esc_attr( $clave ),
				checked( ! empty( $o[ $clave ] ), true, false ),
				esc_html( $texto )
			);
		}

		private function campo_numero( $clave, $min, $max, $sufijo = '', $prefijo = '' ) {
			$o = $this->opciones();
			printf(
				'<label for="mt-%2$s">%7$s<input id="mt-%2$s" type="number" class="small-text" name="%1$s[%2$s]" value="%3$d" min="%4$d" max="%5$d"> %6$s</label>',
				esc_attr( self::OPCION ),
				esc_attr( $clave ),
				(int) $o[ $clave ],
				(int) $min,
				(int) $max,
				esc_html( $sufijo ),
				'' === $prefijo ? '' : esc_html( $prefijo ) . ' '
			);
		}

		private function campo_bloque( $clave ) {
			$o = $this->opciones();
			printf(
				'<label for="mt-%2$s">Número del bloque (data-ad-slot) <input id="mt-%2$s" type="text" class="regular-text" inputmode="numeric" name="%1$s[%2$s]" value="%3$s" placeholder="1234567890"></label>',
				esc_attr( self::OPCION ),
				esc_attr( $clave ),
				esc_attr( $o[ $clave ] )
			);
		}

		public function pagina() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$o      = $this->opciones();
			$nombre = self::OPCION;
			?>
<div class="wrap">
	<?php mt_an_marca( 'MT Anuncios ' . self::VERSION ); ?>
	<h1>MT Anuncios</h1>
	<p>Anuncios de Google AdSense en las entradas, siempre con etiqueta: hasta cuatro en el texto, un bloque Multiplex después del artículo, uno fijo en la barra lateral y una barra fija en la parte inferior. También sirve el archivo /ads.txt (al final de esta página).</p>

	<form method="post" action="options.php">
		<?php settings_fields( 'mt_anuncios_grupo' ); ?>

		<h2 class="title">General</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Estado</th>
				<td><?php $this->campo_casilla( 'activo', 'Mostrar los anuncios en el sitio' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-editor">ID de editor</label></th>
				<td>
					<input id="mt-editor" type="text" class="regular-text" name="<?php echo esc_attr( $nombre ); ?>[editor]" value="<?php echo esc_attr( $o['editor'] ); ?>" placeholder="ca-pub-1234567890123456">
					<p class="description">Está en AdSense › Cuenta › Información de la cuenta.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Script de AdSense</th>
				<td>
					<?php $this->campo_casilla( 'cargar_script', 'Cargarlo solo si la página no lo lleva ya' ); ?>
					<p class="description">Si el script ya está en la cabecera (por ejemplo con Header Footer Code Manager), el plugin lo detecta y no lo duplica.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-etiqueta">Etiqueta</label></th>
				<td>
					<select id="mt-etiqueta" name="<?php echo esc_attr( $nombre ); ?>[etiqueta]">
						<?php foreach ( self::etiquetas_permitidas() as $etiqueta ) : ?>
							<option value="<?php echo esc_attr( $etiqueta ); ?>" <?php selected( $o['etiqueta'], $etiqueta ); ?>><?php echo esc_html( $etiqueta ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description">Siempre se muestra. Google solo admite estas dos etiquetas sobre sus anuncios.</p>
				</td>
			</tr>
		</table>

		<h2 class="title">Quién recibe anuncios</h2>
		<p>Solo se cargan anuncios reales para los públicos marcados. Con sesión iniciada, deben estar marcados todos los roles del usuario. Nunca hagas clic en tus propios anuncios.</p>
		<table class="form-table">
			<tr>
				<th scope="row">Públicos</th>
				<td>
					<fieldset>
						<?php foreach ( self::publicos() as $publico => $nombre_publico ) : ?>
							<label style="display:block;margin-bottom:.3em"><input type="checkbox" name="<?php echo esc_attr( $nombre ); ?>[roles][]" value="<?php echo esc_attr( $publico ); ?>" <?php checked( in_array( $publico, (array) $o['roles'], true ) ); ?>> <?php echo esc_html( $nombre_publico ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description">Recomendado: solo «Visitantes» y «Suscriptor». Las personas que gestionan el sitio no deben generar impresiones ni clics propios.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Marcador</th>
				<td>
					<?php $this->campo_casilla( 'marcador', 'A quien no recibe anuncios y tiene la sesión iniciada, mostrarle un marcador en su lugar' ); ?>
					<p class="description">Así ves dónde cae cada anuncio. Los visitantes sin sesión que no reciben anuncios no ven nada.</p>
				</td>
			</tr>
		</table>

		<h2 class="title">Posiciones</h2>
		<p>Crea en AdSense un bloque para cada posición y pega aquí su número (<code>data-ad-slot</code>): «Display» adaptable para la 1, 2, 2b y 3, «Display» de tamaño fijo 300×600 para la barra lateral, «Multiplex» para la 5 y «Display» adaptable para la barra fija inferior. Una posición sin número no se muestra, ni automática ni con shortcode.</p>
		<table class="form-table">
			<tr>
				<th scope="row">1. Antes del texto</th>
				<td>
					<?php $this->campo_casilla( 'p1_activo', 'Inserción automática' ); ?><br>
					<?php $this->campo_bloque( 'p1_bloque' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row">2. Dentro del texto</th>
				<td>
					<?php $this->campo_casilla( 'p2_activo', 'Inserción automática' ); ?><br>
					<?php $this->campo_bloque( 'p2_bloque' ); ?><br>
					<?php $this->campo_numero( 'p2_porcentaje', 10, 80, '% del texto', 'Hacia el' ); ?>
					<p class="description">Se coloca en el hueco válido más cercano: siempre después de un párrafo y nunca pegado a listas, tablas, imágenes, botones o formularios.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">2b. Dentro del texto (segundo)</th>
				<td>
					<?php $this->campo_casilla( 'p6_activo', 'Inserción automática' ); ?><br>
					<?php $this->campo_bloque( 'p6_bloque' ); ?><br>
					<?php $this->campo_numero( 'p6_porcentaje', 10, 80, '% del texto', 'Hacia el' ); ?><br>
					<?php $this->campo_numero( 'min_palabras_medio2', 0, 10000, 'palabras', 'Solo en entradas de al menos' ); ?>
					<p class="description">Segundo anuncio dentro del texto, con su propio bloque de AdSense («Display» adaptable). Mismas reglas que el de la posición 2 y, además, a la distancia mínima de él. También con <code>[mt_anuncio_medio_2]</code>.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">3. Al final del texto</th>
				<td>
					<?php $this->campo_casilla( 'p3_activo', 'Inserción automática' ); ?><br>
					<?php $this->campo_bloque( 'p3_bloque' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row">4. Barra lateral (fijo)</th>
				<td>
					<?php $this->campo_bloque( 'p4_bloque' ); ?>
					<p class="description">Bloque «Display» de tamaño fijo 300×600. Se coloca con <code>[mt_anuncio_lateral]</code> en la parte de plantilla de la barra lateral (por ejemplo dentro de un grupo fijo/sticky). Solo en las entradas y en pantallas de <?php echo (int) self::LATERAL_DESDE; ?> px o más; en el móvil no se muestra ni se carga. Funciona aunque los demás shortcodes estén desactivados.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">5. Multiplex después del artículo</th>
				<td>
					<?php $this->campo_casilla( 'p5_activo', 'Inserción automática' ); ?><br>
					<?php $this->campo_bloque( 'p5_bloque' ); ?>
					<p class="description">Bloque «Multiplex» (cuadrícula de anuncios con aspecto de artículos recomendados). Se añade después del texto y de los botones de compartir. También con <code>[mt_anuncio_multiplex]</code>.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">6. Barra fija inferior</th>
				<td>
					<?php $this->campo_casilla( 'p7_activo', 'Mostrar la barra fija en la parte inferior de la pantalla' ); ?><br>
					<?php $this->campo_bloque( 'p7_bloque' ); ?><br>
					<label for="mt-p7-alto">Tamaño en el móvil
						<select id="mt-p7-alto" name="<?php echo esc_attr( $nombre ); ?>[p7_alto_movil]">
							<option value="50" <?php selected( (int) $o['p7_alto_movil'], 50 ); ?>>320×50</option>
							<option value="100" <?php selected( (int) $o['p7_alto_movil'], 100 ); ?>>320×100</option>
						</select>
					</label><br>
					<?php $this->campo_casilla( 'p7_escritorio', 'También en el escritorio (728×90, desde ' . self::LATERAL_DESDE . ' px)' ); ?><br>
					<?php $this->campo_casilla( 'p7_portada', 'También en la portada' ); ?>
					<p class="description">Bloque «Display» adaptable: el tamaño lo fija el plugin para que la barra nunca tape más de lo indicado. Aparece después del primer desplazamiento, lleva etiqueta y un botón para cerrarla (queda cerrada hasta que se cierra el navegador), deja sitio debajo de la página para no tapar el contenido y desaparece si Google no tiene anuncio. Mismas reglas que los demás anuncios (tipos de contenido, exclusiones, casilla de la entrada, quién recibe anuncios). Sin marcador de vista previa. <strong>Desactiva en AdSense los anuncios «Anchor» de los anuncios automáticos</strong>, para no tener dos barras.</p>
				</td>
			</tr>
		</table>

		<h2 class="title">Shortcodes</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Shortcodes</th>
				<td>
					<?php $this->campo_casilla( 'shortcodes', 'Activar los shortcodes' ); ?><br>
<?php $this->campo_casilla( 'portada', 'Permitirlos también en la portada (plantilla de inicio del editor del sitio)' ); ?>
					<p class="description">
						<code>[mt_anuncio_antes]</code> usa el bloque de la posición 1, <code>[mt_anuncio_medio]</code> el de la 2, <code>[mt_anuncio_medio_2]</code> el de la 2b, <code>[mt_anuncio_final]</code> el de la 3 y <code>[mt_anuncio_multiplex]</code> el de la 5. <code>[mt_anuncio_lateral]</code> (posición 4) tiene sus propias reglas: ver arriba.<br>
						Escribe el shortcode (bloque «Shortcode») donde quieras el anuncio dentro de una entrada. En esa entrada, la posición ya no se inserta de forma automática.<br>
						Siguen las mismas reglas que los automáticos (tipos de contenido, exclusiones, casilla de la entrada, quién recibe anuncios), salvo el mínimo de palabras. Cada shortcode funciona una sola vez por página. Con los shortcodes desactivados no muestran nada.<br>
En la portada se colocan en la plantilla de inicio y no se insertan anuncios automáticos.
					</p>
				</td>
			</tr>
		</table>

		<h2 class="title">Reglas de seguridad</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Entradas sin anuncios</th>
				<td><?php $this->campo_numero( 'min_palabras', 0, 2000, 'palabras como mínimo para mostrar anuncios' ); ?></td>
			</tr>
			<tr>
				<th scope="row">Entradas cortas</th>
				<td>
					<?php $this->campo_numero( 'min_palabras_medio', 0, 5000, 'palabras se muestra un solo anuncio:', 'Con menos de' ); ?>
					<label for="mt-corto-posicion" class="screen-reader-text">Posición del único anuncio en las entradas cortas</label>
					<select id="mt-corto-posicion" name="<?php echo esc_attr( $nombre ); ?>[corto_posicion]">
						<option value="final" <?php selected( $o['corto_posicion'], 'final' ); ?>>al final del texto</option>
						<option value="antes" <?php selected( $o['corto_posicion'], 'antes' ); ?>>antes del texto</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row">Distancia entre anuncios</th>
				<td><?php $this->campo_numero( 'distancia', 50, 1000, 'palabras como mínimo entre cada anuncio dentro del texto y los demás' ); ?></td>
			</tr>
			<tr>
				<th scope="row">Espacio reservado</th>
				<td>
					<?php $this->campo_numero( 'alto_movil', 0, 600, 'px', 'Móvil' ); ?> &nbsp; <?php $this->campo_numero( 'alto_escritorio', 0, 600, 'px', 'Escritorio' ); ?>
					<p class="description">Altura que se guarda antes de que cargue el anuncio, para que la página no dé saltos.</p>
				</td>
			</tr>
		</table>

		<h2 class="title">Dónde se muestran</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Tipos de contenido</th>
				<td>
					<?php foreach ( $this->tipos_disponibles() as $tipo => $etiqueta_tipo ) : ?>
						<label style="margin-right:1em"><input type="checkbox" name="<?php echo esc_attr( $nombre ); ?>[tipos][]" value="<?php echo esc_attr( $tipo ); ?>" <?php checked( in_array( $tipo, (array) $o['tipos'], true ) ); ?>> <?php echo esc_html( $etiqueta_tipo ); ?></label>
					<?php endforeach; ?>
					<p class="description">Recomendado: solo «Entradas». Las páginas legales y de contacto no deben llevar anuncios.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Categorías excluidas</th>
				<td>
					<?php
					$categorias = get_categories( array( 'hide_empty' => false ) );
					foreach ( $categorias as $categoria ) :
						?>
						<label style="margin-right:1em"><input type="checkbox" name="<?php echo esc_attr( $nombre ); ?>[excluir_categorias][]" value="<?php echo esc_attr( $categoria->term_id ); ?>" <?php checked( in_array( (int) $categoria->term_id, array_map( 'intval', (array) $o['excluir_categorias'] ), true ) ); ?>> <?php echo esc_html( $categoria->name ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-ids">Entradas excluidas</label></th>
				<td>
					<input id="mt-ids" type="text" class="regular-text" name="<?php echo esc_attr( $nombre ); ?>[excluir_ids]" value="<?php echo esc_attr( $o['excluir_ids'] ); ?>" placeholder="12, 345">
					<p class="description">Números de ID separados por comas. También hay una casilla «No mostrar anuncios» en el editor de cada entrada.</p>
				</td>
			</tr>
		</table>

		<h2 class="title">ads.txt</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Estado</th>
				<td>
					<?php $this->campo_casilla( 'ads_txt_activo', 'Servir el archivo /ads.txt desde este plugin' ); ?>
					<?php if ( ( function_exists( 'AdsTxt\display_ads_txt' ) || function_exists( 'tenup_display_ads_txt' ) ) ) : ?>
						<p class="description"><strong>Ahora lo sirve Ads.txt Manager.</strong> Al desactivar ese plugin, MT Anuncios lo sirve con el contenido de abajo.</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mt-ads-txt">Contenido</label></th>
				<td>
					<textarea id="mt-ads-txt" class="large-text code" rows="10" name="<?php echo esc_attr( $nombre ); ?>[ads_txt]"><?php echo esc_textarea( $o['ads_txt'] ); ?></textarea>
					<p class="description">Una entrada por línea. Si falta la línea de AdSense, se añade sola al principio con el ID de editor de arriba. <a href="<?php echo esc_url( home_url( '/ads.txt' ) ); ?>" target="_blank" rel="noopener">Ver /ads.txt</a></p>
					<?php foreach ( $this->avisos_ads_txt() as $aviso ) : ?>
						<p class="description" style="color:#b32d2e"><?php echo esc_html( $aviso ); ?></p>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>

		<h2 class="title">Desinstalación</h2>
		<table class="form-table">
			<tr>
				<th scope="row">Datos del plugin</th>
				<td>
					<?php $this->campo_casilla( 'borrar_datos', 'Al eliminar el plugin, borrar todos sus datos' ); ?>
					<p class="description">Se borran los ajustes (también el contenido de ads.txt) y la casilla «No mostrar anuncios» de todas las entradas. Desactivar o actualizar el plugin no borra nada. Sin esta casilla, los datos se conservan para una futura reinstalación.</p>
				</td>
			</tr>
		</table>

		<?php submit_button( 'Guardar cambios' ); ?>
	</form>

	<?php mt_an_seccion_json(); ?>
</div>
			<?php
		}
	}

	MT_Anuncios::iniciar();

endif;

/* -------------------------------------------------------------------------
 * Marca de MasterTutoriales: logo y enlaces en la pantalla del plugin
 * y en la lista de plugins.
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'mt_an_marca' ) ) {
	/**
	 * Cabecera con el logo de MT (icono del sitio), el nombre del plugin y los enlaces.
	 *
	 * @param string $plugin Nombre y versión del plugin.
	 */
	function mt_an_marca( $plugin ) {
		$logo = get_site_icon_url( 80 );
		?>
		<div class="mt-marca">
			<?php if ( $logo ) : ?>
				<img class="mt-marca__logo" src="<?php echo esc_url( $logo ); ?>" width="40" height="40" alt="">
			<?php endif; ?>
			<div class="mt-marca__texto">
				<strong>MasterTutoriales</strong>
				<span><?php echo esc_html( $plugin ); ?></span>
			</div>
			<nav class="mt-marca__enlaces" aria-label="Enlaces de MasterTutoriales">
				<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">mastertutoriales.com</a>
				<a href="https://github.com/MasterTutoriales/mt-plugins" target="_blank" rel="noopener">GitHub</a>
			</nav>
		</div>
		<style>
			.mt-marca{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:16px 0 8px;padding:12px 16px;background:#fff;border:1px solid #dcdcde;border-left:4px solid #EC0008;border-radius:4px;max-width:1100px;box-sizing:border-box}
			.mt-marca__logo{border-radius:8px;flex:0 0 auto}
			.mt-marca__texto{display:flex;flex-direction:column;line-height:1.3}
			.mt-marca__texto strong{font-size:15px}
			.mt-marca__texto span{color:#50575e}
			.mt-marca__enlaces{margin-left:auto;display:flex;gap:16px}
			.mt-marca__enlaces a{text-decoration:none;font-weight:600}
		</style>
		<?php
	}
}

add_filter(
	'plugin_row_meta',
	function ( $enlaces, $archivo ) {
		if ( plugin_basename( __FILE__ ) === $archivo ) {
			$enlaces[] = '<a href="https://mastertutoriales.com/" target="_blank" rel="noopener">MasterTutoriales</a>';
			$enlaces[] = '<a href="https://github.com/MasterTutoriales/mt-plugins" target="_blank" rel="noopener">GitHub</a>';
		}
		return $enlaces;
	},
	10,
	2
);

/* -------------------------------------------------------------------------
 * Exportar e importar los ajustes en un archivo JSON.
 * ---------------------------------------------------------------------- */

add_action( 'admin_post_mt_an_exportar', 'mt_an_exportar' );
add_action( 'admin_post_mt_an_importar', 'mt_an_importar' );

/** Descarga los ajustes del plugin como archivo JSON. */
function mt_an_exportar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado', 403 );
	}
	check_admin_referer( 'mt_an_exportar' );
	$datos = array(
		'plugin'    => 'mt-anuncios',
		'version'   => MT_Anuncios::VERSION,
		'exportado' => gmdate( 'c' ),
		'sitio'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		'ajustes'   => mt_an_ajustes_exportables(),
	);
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="mt-anuncios-ajustes-' . gmdate( 'Y-m-d' ) . '.json"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo wp_json_encode( $datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON descargado como archivo adjunto.
	exit;
}

/** Lee un archivo JSON exportado por este plugin y aplica sus ajustes (siempre saneados). */
function mt_an_importar() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No autorizado', 403 );
	}
	check_admin_referer( 'mt_an_importar' );
	$error   = '';
	$archivo = isset( $_FILES['mt_an_archivo'] ) && is_array( $_FILES['mt_an_archivo'] ) ? $_FILES['mt_an_archivo'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Solo se lee el archivo temporal; su contenido se valida abajo.
	$tmp     = isset( $archivo['tmp_name'] ) ? (string) $archivo['tmp_name'] : '';

	if ( '' === $tmp || ! isset( $archivo['error'] ) || UPLOAD_ERR_OK !== (int) $archivo['error'] || ! is_uploaded_file( $tmp ) ) {
		$error = 'No se ha recibido ningún archivo.';
	} elseif ( (int) $archivo['size'] > 1048576 ) {
		$error = 'El archivo es demasiado grande (máximo 1 MB).';
	} else {
		$json = json_decode( (string) file_get_contents( $tmp ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Archivo temporal de la subida.
		if ( ! is_array( $json ) || ! isset( $json['plugin'], $json['ajustes'] ) || ! is_array( $json['ajustes'] ) ) {
			$error = 'El archivo no es una exportación válida de MT Anuncios.';
		} elseif ( 'mt-anuncios' !== $json['plugin'] ) {
			$error = 'Este archivo es de otro plugin (' . sanitize_key( (string) $json['plugin'] ) . '), no de MT Anuncios.';
		} else {
			$error = (string) mt_an_ajustes_importar( $json['ajustes'] );
		}
	}

	set_transient(
		'mt_an_json_aviso_' . get_current_user_id(),
		'' === $error ? array( 'success', 'Ajustes importados. Revísalos antes de seguir.' ) : array( 'error', $error ),
		120
	);
	wp_safe_redirect( admin_url( 'options-general.php?page=mt-anuncios' ) . '#mt_an-json' );
	exit;
}

/** Sección «Exportar e importar ajustes» de la pantalla de ajustes (fuera de otros formularios). */
function mt_an_seccion_json() {
	$aviso = get_transient( 'mt_an_json_aviso_' . get_current_user_id() );
	delete_transient( 'mt_an_json_aviso_' . get_current_user_id() );
	?>
	<h2 class="title" id="mt_an-json">Exportar e importar ajustes</h2>
	<?php if ( is_array( $aviso ) && 2 === count( $aviso ) ) : ?>
		<div class="notice notice-<?php echo 'success' === $aviso[0] ? 'success' : 'error'; ?> inline"><p><?php echo esc_html( $aviso[1] ); ?></p></div>
	<?php endif; ?>
	<p>Guarda una copia de los ajustes en un archivo <code>.json</code> o cárgala en otro sitio. Incluye todos los ajustes de esta página, también el contenido de ads.txt.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:16px">
		<?php wp_nonce_field( 'mt_an_exportar' ); ?>
		<input type="hidden" name="action" value="mt_an_exportar">
		<button type="submit" class="button">Descargar ajustes (.json)</button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:inline-block" onsubmit="return confirm('Los ajustes actuales se sustituirán por los del archivo. ¿Seguir?');">
		<?php wp_nonce_field( 'mt_an_importar' ); ?>
		<input type="hidden" name="action" value="mt_an_importar">
		<label for="mt_an-archivo" class="screen-reader-text">Archivo de ajustes</label>
		<input id="mt_an-archivo" type="file" name="mt_an_archivo" accept=".json,application/json" required>
		<button type="submit" class="button">Importar</button>
	</form>
	<p class="description">Solo se aceptan archivos exportados por MT Anuncios (máximo 1 MB). Todo se vuelve a validar al importar, como si lo guardaras a mano.</p>
	<?php
}

/** Ajustes que se exportan: todos (no hay datos secretos). */
function mt_an_ajustes_exportables() {
	$o = get_option( MT_Anuncios::OPCION, array() );
	return wp_parse_args( is_array( $o ) ? $o : array(), MT_Anuncios::predeterminadas() );
}

/**
 * Aplica los ajustes importados. update_option() los pasa por MT_Anuncios::sanear(),
 * registrado con register_setting(), igual que al guardar el formulario.
 *
 * @param array $datos Ajustes del archivo.
 * @return string Error o ''.
 */
function mt_an_ajustes_importar( $datos ) {
	if ( ! has_filter( 'sanitize_option_' . MT_Anuncios::OPCION ) ) {
		return 'No se han podido validar los ajustes: no se ha importado nada.';
	}
	// Solo las claves conocidas y con el tipo esperado (lista o valor simple); el resto se ignora.
	$pre    = MT_Anuncios::predeterminadas();
	$limpio = array();
	foreach ( $pre as $clave => $valor ) {
		if ( ! array_key_exists( $clave, $datos ) ) {
			continue;
		}
		if ( is_array( $valor ) ? is_array( $datos[ $clave ] ) : is_scalar( $datos[ $clave ] ) ) {
			$limpio[ $clave ] = is_array( $valor ) ? $datos[ $clave ] : wp_slash( (string) $datos[ $clave ] );
		}
	}
	update_option( MT_Anuncios::OPCION, wp_parse_args( $limpio, $pre ) );
	return '';
}
