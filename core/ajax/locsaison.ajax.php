<?php

try {
	require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
	include_file('core', 'authentification', 'php');

	if (!isConnect('admin')) {
		throw new Exception(__('401 - Accès non autorisé', __FILE__));
	}

	ajax::init();

	if (init('action') == 'stays' || init('action') == 'sync') {
		$eqLogic = locsaison::byId(init('id'));
		if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'locsaison') {
			throw new Exception(__('Logement introuvable', __FILE__) . ' : ' . init('id'));
		}
		if (init('action') == 'sync') {
			$eqLogic->tick(true);
		}
		$syncOk = $eqLogic->getCmd('info', 'sync_ok');
		$lastSync = $eqLogic->getCmd('info', 'last_sync');
		ajax::success(array(
			'stays' => $eqLogic->upcomingStays(),
			'syncOk' => is_object($syncOk) ? $syncOk->execCmd() : '',
			'lastSync' => is_object($lastSync) ? $lastSync->execCmd() : '',
		));
	}

	if (init('action') == 'demo') {
		ajax::success(locsaison::writeDemoCalendar(init('arrival', 10), init('duration', 10)));
	}

	throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
	ajax::error(displayException($e), $e->getCode());
}
