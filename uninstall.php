<?php
// SPDX-FileCopyrightText: 2026 Angel I. Matos Rivas <https://mastertutoriales.com>
// SPDX-License-Identifier: GPL-3.0-or-later

/**
 * Desinstalación de MT Anuncios.
 *
 * Solo borra los datos si en Ajustes › MT Anuncios › Desinstalación
 * está marcada la casilla «Al eliminar el plugin, borrar todos sus datos».
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$mt_anuncios_opciones = get_option( 'mt_anuncios', array() );

if ( is_array( $mt_anuncios_opciones ) && ! empty( $mt_anuncios_opciones['borrar_datos'] ) ) {
	delete_option( 'mt_anuncios' );
	delete_post_meta_by_key( '_mt_anuncios_off' );
}
