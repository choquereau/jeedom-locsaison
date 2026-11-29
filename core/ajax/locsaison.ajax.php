<?php

try {
	require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
	include_file('core', 'authentification', 'php');

	if (!isConnect('admin')) {
		throw new Exception(__('401 - Accès non autorisé', __FILE__));
	}

	ajax::init();

	$action = init('action');

	if ($action == 'testSources') {
		ajax::success(locsaison::previewSources(init('sources'), array(
			'checkinTime' => init('checkinTime'),
			'checkoutTime' => init('checkoutTime'),
			'preArrivalHours' => init('preArrivalHours', 3),
			'ignoreKeywords' => init('ignoreKeywords'),
		)));
	}

	if ($action == 'demo') {
		if (config::byKey('devMode', 'locsaison', 0) != 1) {
			throw new Exception(__('Le calendrier de démonstration est réservé au mode développeur', __FILE__));
		}
		ajax::success(locsaison::writeDemoCalendar(init('arrival', 10), init('duration', 10)));
	}

	if (in_array($action, array('stays', 'sync', 'testActions'))) {
		$eqLogic = locsaison::byId(init('id'));
		if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'locsaison') {
			throw new Exception(__('Logement introuvable, sauvegardez-le d\'abord', __FILE__));
		}
		if ($action == 'testActions') {
			$actions = json_decode(init('actions'), true);
			ajax::success($eqLogic->testActions(init('type'), is_array($actions) ? $actions : null, init('label')));
		}
		if ($action == 'sync') {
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

	throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . $action);
} catch (Exception $e) {
	ajax::error(displayException($e), $e->getCode());
}
