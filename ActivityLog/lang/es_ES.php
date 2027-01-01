<?php

$i18n = [

	'al_lang_Title'				=> 'Registro de actividad',
	'al_lang_Description'		=> 'Registro de auditoría de solo lectura de inicios y cierres de sesión y de la actividad de administración.',

	'al_lang_tab_log'			=> 'Registro',
	'al_lang_tab_settings'		=> 'Retención y limpieza',
	'al_lang_readonly_note'		=> 'Este registro es de solo lectura. Los eventos se registran automáticamente; la única acción de gestión disponible es eliminar los registros antiguos.',

	'al_lang_event'				=> 'Evento',
	'al_lang_all_events'		=> 'Todos los eventos',
	'al_lang_user'				=> 'Usuario',
	'al_lang_from'				=> 'Desde',
	'al_lang_to'				=> 'Hasta',
	'al_lang_filter'			=> 'Filtrar',
	'al_lang_reset'				=> 'Restablecer',
	'al_lang_time'				=> 'Fecha y hora',
	'al_lang_ip'				=> 'Dirección IP',
	'al_lang_details'			=> 'Detalles',
	'al_lang_source'			=> 'Origen',
	'al_lang_core'				=> 'Núcleo',
	'al_lang_plugin'			=> 'Plugin',
	'al_lang_pager'				=> 'Página %1$d de %2$d (%3$d registros)',
	'al_lang_prev'				=> 'Anterior',
	'al_lang_next'				=> 'Siguiente',
	'al_lang_no_records'		=> 'Ningún registro coincide con los filtros actuales.',

	'al_lang_stat_total'		=> 'Registros almacenados',
	'al_lang_stat_oldest'		=> 'Registro más antiguo',
	'al_lang_stat_size'			=> 'Tamaño del archivo',
	'al_lang_stat_core_failed'	=> 'Inicios de sesión fallidos (núcleo)',

	'al_lang_retention'			=> 'Periodo de conservación',
	'al_lang_retention_hint'	=> 'Los registros anteriores al periodo seleccionado se eliminan automáticamente (como máximo, una vez al día) y al guardar. Al seleccionar «Para siempre» se desactiva la limpieza automática.',
	'al_lang_size_note'		=> 'La rotación se basa en el tamaño del archivo: el registro activo rota al alcanzar los 5 MB y se conservan las 5 versiones anteriores. Se trata de un límite de tamaño, no de tiempo.',
	'al_lang_keep_for'			=> 'Conservar los registros durante',
	'al_lang_forever'			=> 'Para siempre',
	'al_lang_days'				=> 'días',
	'al_lang_save'				=> 'Guardar',

	'al_lang_delete_older'		=> 'Eliminar registros antiguos',
	'al_lang_delete_older_hint'	=> 'Elimina los registros de este plugin que tengan más antigüedad que el número de días indicado. Esto no afecta al registro de inicios de sesión fallidos del núcleo.',
	'al_lang_older_than'		=> 'Con más de (días)',
	'al_lang_delete_now'		=> 'Eliminar ahora',

	'al_lang_delete_all'		=> 'Eliminar todos los registros',
	'al_lang_delete_all_hint'	=> 'Elimina todos los registros almacenados por este plugin. Esta acción no se puede deshacer. El registro de inicios de sesión fallidos del núcleo se gestiona desde la página de Soporte.',
	'al_lang_confirm_delete'	=> '¿Estás seguro? Esta acción no se puede deshacer.',

	'al_lang_msg_settings_saved'	=> 'Periodo de conservación guardado y aplicado.',
	'al_lang_msg_pruned'			=> 'Se han eliminado %d registro(s).',
	'al_lang_msg_cleared'			=> 'Se han eliminado %d registro(s).',
	'al_lang_msg_csrf'				=> 'El token de seguridad ha caducado. Inténtalo de nuevo.',

	'al_lang_original'			=> 'Nombre original',
	'al_lang_failed'				=> 'Fallido',
	'al_lang_kind_create'		=> 'creado',
	'al_lang_kind_update'		=> 'actualizado',

	'al_lang_ev_login_success'	=> 'Inicio de sesión',
	'al_lang_ev_login_failed'	=> 'Inicio de sesión fallido',
	'al_lang_ev_logout'			=> 'Cierre de sesión',
	'al_lang_ev_page_save'		=> 'Página guardada',
	'al_lang_ev_page_delete'	=> 'Página eliminada',
	'al_lang_ev_file_upload'	=> 'Archivo subido',
	'al_lang_ev_backup_request'	=> 'Copia de seguridad solicitada',

	'al_lang_ev_file_delete'		=> 'Archivo eliminado',
	'al_lang_ev_file_rename'		=> 'Archivo renombrado',
	'al_lang_folder'		=> 'Carpeta',
	'al_lang_from'		=> 'Era',
	'al_lang_via_simplepress'		=> 'SimplePress',

];
