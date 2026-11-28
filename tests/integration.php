<?php

if (php_sapi_name() !== 'cli') {
	exit(1);
}

require_once __DIR__ . '/../../../core/php/core.inc.php';

$failures = 0;

function check($_label, $_condition) {
	global $failures;
	if ($_condition) {
		echo "OK     $_label\n";
	} else {
		$failures++;
		echo "ECHEC  $_label\n";
	}
}

function variable($_name) {
	$dataStore = dataStore::byTypeLinkIdKey('scenario', -1, $_name);
	return is_object($dataStore) ? $dataStore->getValue() : null;
}

function info($_eqLogic, $_logicalId) {
	$cmd = $_eqLogic->getCmd('info', $_logicalId);
	return is_object($cmd) ? $cmd->execCmd() : null;
}

function waitUntil($_timestamp) {
	while (time() < $_timestamp) {
		sleep(1);
	}
}

$plugin = plugin::byId('locsaison');
if ($plugin->isActive() != 1) {
	$plugin->setIsEnable(1);
}
check('plugin actif', plugin::byId('locsaison')->isActive() == 1);

foreach (array('ls_prep', 'ls_arrival', 'ls_departure') as $name) {
	$dataStore = dataStore::byTypeLinkIdKey('scenario', -1, $name);
	if (is_object($dataStore)) {
		$dataStore->remove();
	}
}

$demo = locsaison::writeDemoCalendar(1, 1);
$start = time();

$eqLogic = new locsaison();
$eqLogic->setName('locsaison-test-' . $start);
$eqLogic->setEqType_name('locsaison');
$eqLogic->setIsEnable(1);
$eqLogic->setIsVisible(1);
$eqLogic->setConfiguration('icalUrls', 'demo.ics');
$eqLogic->setConfiguration('actionPreArrival', array(array('cmd' => 'variable', 'options' => array('name' => 'ls_prep', 'value' => 'prep #logement# #code# #tel4#'))));
$eqLogic->setConfiguration('actionArrival', array(array('cmd' => 'variable', 'options' => array('name' => 'ls_arrival', 'value' => 'arrivee #arrivee#'))));
$eqLogic->setConfiguration('actionDeparture', array(array('cmd' => 'variable', 'options' => array('name' => 'ls_departure', 'value' => 'depart #depart#'))));
$eqLogic->save();

try {
	check('15 commandes créées', count($eqLogic->getCmd()) == 15);
	check('valeurs par défaut', $eqLogic->getConfiguration('checkinTime') == '15:00' && $eqLogic->getConfiguration('checkoutTime') == '11:00' && $eqLogic->getConfiguration('preArrivalHours') == 3 && $eqLogic->getConfiguration('ignoreKeywords') == 'Airbnb (Not available)');
	check('synchronisation réussie', info($eqLogic, 'sync_ok') == 1);
	check('phase préparation', info($eqLogic, 'phase') == 'preparation' && info($eqLogic, 'preparation') == 1 && info($eqLogic, 'occupied') == 0);
	check('prochaine arrivée publiée', info($eqLogic, 'next_checkin') == $demo['checkin']);
	check('code et téléphone publiés', info($eqLogic, 'reservation_code') == 'HMDEMO0001' && info($eqLogic, 'phone_last4') == '1234');
	check('action de préparation exécutée avec ses variables', variable('ls_prep') == 'prep ' . $eqLogic->getName() . ' HMDEMO0001 1234');
	check('arrivée pas encore déclenchée', variable('ls_arrival') === null);
	check('liste des séjours', count($eqLogic->upcomingStays()) == 1);

	waitUntil($start + 62);
	locsaison::cron();
	check('phase occupé', info($eqLogic, 'phase') == 'occupe' && info($eqLogic, 'occupied') == 1);
	check('action d\'arrivée exécutée', variable('ls_arrival') == 'arrivee ' . $demo['checkin']);
	check('départ pas encore déclenché', variable('ls_departure') === null);

	$refresh = $eqLogic->getCmd('action', 'refresh');
	$refresh->execCmd();
	check('rafraîchir ne rejoue rien', variable('ls_departure') === null);

	waitUntil($start + 123);
	locsaison::cron();
	check('phase libre', info($eqLogic, 'phase') == 'libre' && info($eqLogic, 'occupied') == 0);
	check('action de départ exécutée', variable('ls_departure') == 'depart ' . $demo['checkout']);

	$eqLogic->setConfiguration('icalUrls', 'absent.ics');
	$eqLogic->save();
	check('source en échec signalée', info($eqLogic, 'sync_ok') == 0);
} finally {
	$eqLogic->remove();
	@unlink(locsaison::dataPath() . '/demo.ics');
}

echo ($failures == 0) ? "Tout est bon\n" : "$failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
