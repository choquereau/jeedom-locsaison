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

foreach (user::all() as $user) {
	if ($user->getProfils() == 'admin' && $user->getEnable() == 1) {
		$_SESSION['user'] = $user;
		break;
	}
}

$plugin = plugin::byId('locsaison');
if ($plugin->isActive() != 1) {
	$plugin->setIsEnable(1);
}
check('plugin actif', plugin::byId('locsaison')->isActive() == 1);

foreach (array('ls_prep', 'ls_arrival', 'ls_departure', 'ls_alert', 'ls_manual', 'ls_t1', 'ls_t2', 'ls_t3', 'ls_custom') as $name) {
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
$eqLogic->setConfiguration('actionSyncAlert', array(array('cmd' => 'variable', 'options' => array('name' => 'ls_alert', 'value' => 'alerte #logement# #derniere_synchro#'))));
$eqLogic->setConfiguration('triggers', array(
	array('id' => 'eau', 'name' => 'Chauffe-eau', 'delay' => 30, 'unit' => 'min', 'moment' => 'before_checkin', 'actions' => array(array('cmd' => 'variable', 'options' => array('name' => 'ls_t1', 'value' => 't1 #declencheur# #logement#')))),
	array('id' => 'menage', 'name' => 'Ménage', 'delay' => 0, 'unit' => 'min', 'moment' => 'after_checkout', 'actions' => array(array('cmd' => 'variable', 'options' => array('name' => 'ls_t2', 'value' => 't2 #declencheur# #depart#')))),
	array('id' => '', 'name' => '', 'delay' => 3, 'unit' => 'd', 'moment' => 'after_checkout', 'actions' => array()),
));
$eqLogic->save();

try {
	check('16 commandes créées', count($eqLogic->getCmd()) == 16);
	check('valeurs par défaut', $eqLogic->getConfiguration('checkinTime') == '15:00' && $eqLogic->getConfiguration('checkoutTime') == '11:00' && $eqLogic->getConfiguration('preArrivalHours') == 3 && $eqLogic->getConfiguration('ignoreKeywords') == 'Airbnb (Not available)');
	check('synchronisation réussie', info($eqLogic, 'sync_ok') == 1);
	check('phase préparation', info($eqLogic, 'phase') == 'preparation' && info($eqLogic, 'preparation') == 1 && info($eqLogic, 'occupied') == 0);
	check('prochaine arrivée publiée', info($eqLogic, 'next_checkin') == $demo['checkin']);
	check('code et téléphone publiés', info($eqLogic, 'reservation_code') == 'HMDEMO0001' && info($eqLogic, 'phone_last4') == '1234');
	check('action de préparation exécutée avec ses variables', variable('ls_prep') == 'prep ' . $eqLogic->getName() . ' HMDEMO0001 1234');
	check('arrivée pas encore déclenchée', variable('ls_arrival') === null);
	check('liste des séjours', count($eqLogic->upcomingStays()) == 1);

	$triggers = $eqLogic->getConfiguration('triggers');
	check('déclencheurs normalisés', count($triggers) == 3 && $triggers[2]['id'] != '' && $triggers[2]['name'] != '' && $triggers[2]['delay'] == 24 && $triggers[2]['unit'] == 'h');
	check('déclencheur avant arrivée exécuté', variable('ls_t1') == 't1 Chauffe-eau ' . $eqLogic->getName());
	check('déclencheur après départ pas encore exécuté', variable('ls_t2') === null);
	$rows = $eqLogic->upcomingStays();
	check('échéances des déclencheurs affichées', count($rows[0]['triggers']) == 3 && $rows[0]['triggers'][0]['name'] == 'Chauffe-eau' && $rows[0]['triggers'][0]['done'] === true && $rows[0]['triggers'][1]['done'] === false);

	$triggers[] = array('id' => 'tard', 'name' => 'Ajouté après coup', 'delay' => 45, 'unit' => 'min', 'moment' => 'before_checkin', 'actions' => array(array('cmd' => 'variable', 'options' => array('name' => 'ls_t3', 'value' => 't3'))));
	$eqLogic->setConfiguration('triggers', $triggers);
	$eqLogic->save();
	check('déclencheur ajouté après son heure : pas de rattrapage', variable('ls_t3') === null && count($eqLogic->getConfiguration('triggers')) == 4);

	$custom = $eqLogic->testActions('custom', array(array('cmd' => 'variable', 'options' => array('name' => 'ls_custom', 'value' => 'perso #declencheur# #logement#'))), 'Essai');
	check('test manuel d\'un déclencheur', $custom['executed'] == 1 && variable('ls_custom') == 'perso Essai ' . $eqLogic->getName());

	$preview = locsaison::previewSources('demo.ics', array('checkinTime' => '15:00', 'checkoutTime' => '11:00', 'preArrivalHours' => 3, 'ignoreKeywords' => ''));
	check('test des liens : calendrier lu', $preview['ok'] === true && count($preview['stays']) == 1 && $preview['sources'][0]['events'] == 1 && $preview['sources'][0]['ignored'] == 0);
	$preview = locsaison::previewSources('demo.ics', array('ignoreKeywords' => 'Reserved'));
	check('test des liens : libellé ignoré', $preview['ok'] === true && count($preview['stays']) == 0 && $preview['sources'][0]['ignored'] == 1);
	$preview = locsaison::previewSources("demo.ics\nabsent.ics", array());
	check('test des liens : erreur par source', $preview['ok'] === false && $preview['sources'][0]['ok'] === true && $preview['sources'][1]['ok'] === false && $preview['sources'][1]['error'] != '');

	$manual = $eqLogic->testActions('departure', array(array('cmd' => 'variable', 'options' => array('name' => 'ls_manual', 'value' => 'manuel #logement# #code#'))));
	check('test manuel des actions', $manual['executed'] == 1 && count($manual['errors']) == 0 && $manual['fictitious'] === false && variable('ls_manual') == 'manuel ' . $eqLogic->getName() . ' HMDEMO0001');
	check('test manuel : le départ réel n\'est pas déclenché', variable('ls_departure') === null);

	$html = $eqLogic->toHtml('dashboard');
	check('tuile dashboard', strpos($html, 'locsaisonWidget') !== false && strpos($html, 'data-phase="preparation"') !== false && strpos($html, 'label-warning') !== false && strpos($html, 'data-eqLogic_id="' . $eqLogic->getId() . '"') !== false);
	check('tuile mobile', strpos($eqLogic->toHtml('mobile'), 'locsaisonWidget') !== false);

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
	check('déclencheur après départ exécuté', variable('ls_t2') == 't2 Ménage ' . $demo['checkout']);
	check('déclencheur ajouté après coup jamais exécuté pour ce séjour', variable('ls_t3') === null);

	check('tuile libre après le séjour', strpos($eqLogic->toHtml('dashboard'), 'data-phase="libre"') !== false);
	$health = locsaison::health();
	$mine = null;
	foreach ($health as $entry) {
		if (strpos($entry['test'], $eqLogic->getName()) !== false) {
			$mine = $entry;
		}
	}
	check('santé : calendrier lu', is_array($mine) && $mine['state'] === true);

	$eqLogic->setConfiguration('icalUrls', 'absent.ics');
	$eqLogic->save();
	check('source en échec signalée', info($eqLogic, 'sync_ok') == 0);
	check('pas d\'alerte tant que le délai n\'est pas dépassé', info($eqLogic, 'sync_stale') == 0 && variable('ls_alert') === null);

	$staleSince = time() - 7 * 3600;
	$eqLogic->setCache('lastSyncOk', $staleSince);
	$eqLogic->tick(true);
	check('alerte calendrier non lu', info($eqLogic, 'sync_stale') == 1 && variable('ls_alert') == 'alerte ' . $eqLogic->getName() . ' ' . date('d/m/Y H:i', $staleSince));
	check('tuile : calendrier non lu', strpos($eqLogic->toHtml('dashboard'), 'label-danger') !== false);
	$found = false;
	foreach (message::byPlugin('locsaison') as $message) {
		if (strpos($message->getMessage(), $eqLogic->getName()) !== false) {
			$found = true;
			$message->remove();
		}
	}
	check('message ajouté au centre de messages', $found);
	$alert = dataStore::byTypeLinkIdKey('scenario', -1, 'ls_alert');
	$alert->remove();
	$eqLogic->tick(true);
	check('alerte lancée une seule fois', variable('ls_alert') === null);

	locsaison::writeDemoCalendar(30, 30);
	$eqLogic->setConfiguration('icalUrls', 'demo.ics');
	$eqLogic->save();
	check('retour à la normale', info($eqLogic, 'sync_stale') == 0 && info($eqLogic, 'sync_ok') == 1);
} finally {
	$eqLogic->remove();
	@unlink(locsaison::dataPath() . '/demo.ics');
}

echo ($failures == 0) ? "Tout est bon\n" : "$failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
