<?php

if (php_sapi_name() !== 'cli') {
	exit(1);
}

require_once __DIR__ . '/../core/class/locsaisonIcal.class.php';
require_once __DIR__ . '/../core/class/locsaisonEngine.class.php';

const TZ = 'Europe/Paris';

$failures = 0;
$checks = 0;

function check($_label, $_condition) {
	global $failures, $checks;
	$checks++;
	if (!$_condition) {
		$failures++;
		echo "ECHEC  $_label\n";
	}
}

function ts($_value) {
	$dateTime = new DateTime($_value, new DateTimeZone(TZ));
	return $dateTime->getTimestamp();
}

function calendar(array $_events) {
	$lines = array('BEGIN:VCALENDAR', 'VERSION:2.0');
	foreach ($_events as $event) {
		$lines[] = 'BEGIN:VEVENT';
		foreach ($event as $line) {
			$lines[] = $line;
		}
		$lines[] = 'END:VEVENT';
	}
	$lines[] = 'END:VCALENDAR';
	return implode("\r\n", $lines) . "\r\n";
}

function stays(array $_calendars, $_now, array $_ignore = array('Airbnb (Not available)')) {
	$parsed = array();
	foreach ($_calendars as $content) {
		$parsed[] = locsaisonIcal::parse($content, TZ);
	}
	return locsaisonEngine::buildStays($parsed, array(
		'timezone' => TZ,
		'checkinTime' => '15:00',
		'checkoutTime' => '11:00',
		'ignoreKeywords' => $_ignore,
	), $_now);
}

function trigger($_id, $_reference, $_offsetMinutes) {
	return array('id' => $_id, 'reference' => $_reference, 'offset' => $_offsetMinutes * 60);
}

function simulate($_from, $_to, $_feed, array &$_context, $_prepHours = 3, $_step = 300, $_triggers = array()) {
	$log = array();
	for ($now = ts($_from); $now <= ts($_to); $now += $_step) {
		$feed = is_callable($_feed) ? $_feed($now) : $_feed;
		$fresh = ($feed !== null);
		if ($fresh) {
			$_context['stays'] = $feed;
		}
		if (!isset($_context['stays'])) {
			continue;
		}
		$result = locsaisonEngine::tick($_context['stays'], $_context['registry'], $now, array(
			'prepHours' => $_prepHours,
			'initialized' => $_context['initialized'],
			'feedFresh' => $fresh,
			'timezone' => TZ,
			'triggers' => is_callable($_triggers) ? $_triggers($now) : $_triggers,
			'knownTriggers' => isset($_context['known']) ? $_context['known'] : null,
		));
		$_context['registry'] = $result['registry'];
		$_context['known'] = $result['knownTriggers'];
		$_context['initialized'] = true;
		$_context['state'] = $result['state'];
		$_context['stays_out'] = $result['stays'];
		foreach ($result['fire'] as $event) {
			$log[] = (($event['type'] == 'custom') ? $event['trigger'] : $event['type']) . '@' . date('d H:i', $now);
		}
	}
	return $log;
}

function context() {
	return array('registry' => array(), 'initialized' => false);
}

date_default_timezone_set(TZ);

$airbnb = calendar(array(
	array(
		'DTEND;VALUE=DATE:20270105',
		'DTSTART;VALUE=DATE:20270102',
		'UID:aaa111@airbnb.com',
		'DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/de',
		' tails/HMABCDEF12\nPhone Number (Last 4 Digits): 4321',
		'SUMMARY:Reserved',
	),
	array(
		'DTEND;VALUE=DATE:20270110',
		'DTSTART;VALUE=DATE:20270107',
		'UID:blocked@airbnb.com',
		'SUMMARY:Airbnb (Not available)',
	),
	array(
		'DTSTART;VALUE=DATE:20270112',
		'DTEND;VALUE=DATE:20270114',
		'UID:cancelled@airbnb.com',
		'STATUS:CANCELLED',
		'SUMMARY:Reserved',
	),
));

$events = locsaisonIcal::parse($airbnb, TZ);
check('iCal : 2 événements lus, annulé exclu', count($events) == 2);
check('iCal : journée entière', $events[0]['allDay'] === true && $events[0]['startDate'] == '2027-01-02' && $events[0]['endDate'] == '2027-01-05');
check('iCal : ligne repliée et texte échappé', strpos($events[0]['description'], 'details/HMABCDEF12') !== false && strpos($events[0]['description'], "\n") !== false);

$timed = locsaisonIcal::parse(calendar(array(
	array('UID:t1', 'DTSTART:20270102T140000Z', 'DTEND:20270102T160000Z', 'SUMMARY:A\, B'),
	array('UID:t2', 'DTSTART;TZID=America/New_York:20270102T090000', 'DTEND;TZID=America/New_York:20270102T100000', 'SUMMARY:NY', 'BEGIN:VALARM', 'DESCRIPTION:alarme', 'END:VALARM', 'DESCRIPTION:vraie'),
	array('UID:t3', 'DTSTART;VALUE=DATE:20270301', 'SUMMARY:sans fin'),
)), TZ);
check('iCal : heure UTC', $timed[0]['allDay'] === false && $timed[0]['startTs'] == ts('2027-01-02 15:00') && $timed[0]['summary'] == 'A, B');
check('iCal : TZID', $timed[1]['startTs'] == ts('2027-01-02 15:00') && $timed[1]['description'] == 'vraie');
check('iCal : DTEND absent', $timed[2]['endDate'] == '2027-03-02');

$invalid = false;
try {
	locsaisonIcal::parse('<html>erreur</html>', TZ);
} catch (Exception $e) {
	$invalid = true;
}
check('iCal : contenu invalide rejeté', $invalid);

$list = stays(array($airbnb), ts('2027-01-01 10:00'));
check('Séjours : jours bloqués ignorés', count($list) == 1);
check('Séjours : horaires appliqués', $list[0]['checkin'] == ts('2027-01-02 15:00') && $list[0]['checkout'] == ts('2027-01-05 11:00'));
check('Séjours : nuits, code, téléphone', $list[0]['nights'] == 3 && $list[0]['code'] == 'HMABCDEF12' && $list[0]['phone4'] == '4321');

$booking = calendar(array(
	array('DTSTART;VALUE=DATE:20270102', 'DTEND;VALUE=DATE:20270105', 'UID:bk1@booking.com', 'SUMMARY:CLOSED - Not available'),
	array('DTSTART;VALUE=DATE:20270105', 'DTEND;VALUE=DATE:20270108', 'UID:bk2@booking.com', 'SUMMARY:CLOSED - Not available'),
));
$merged = stays(array($airbnb, $booking), ts('2027-01-01 10:00'));
check('Séjours : doublon Airbnb/Booking fusionné', count($merged) == 2 && $merged[0]['key'] == 'aaa111@airbnb.com' && $merged[1]['key'] == 'bk2@booking.com');

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-06 10:00', $list, $context);
check('Cycle normal : ' . implode(', ', $log), $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@05 11:00'));
check('Cycle normal : libre à la fin', $context['state']['phase'] == 'libre');

$context = context();
simulate('2027-01-02 13:00', '2027-01-02 13:00', $list, $context);
check('Phase préparation', $context['state']['phase'] == 'preparation' && $context['state']['hoursBefore'] == 2.0 && $context['state']['checkinToday'] === true);
simulate('2027-01-03 09:00', '2027-01-03 09:00', $list, $context);
check('Phase occupé', $context['state']['phase'] == 'occupe' && $context['state']['current']['key'] == 'aaa111@airbnb.com' && $context['state']['hoursBefore'] == -1);

$context = context();
$log = simulate('2027-01-03 09:00', '2027-01-06 10:00', $list, $context);
check('Installation pendant un séjour : seul le départ part (' . implode(', ', $log) . ')', $log === array('departure@05 11:00'));

$context = context();
$log = simulate('2027-01-02 13:00', '2027-01-02 16:00', $list, $context);
check('Installation pendant la préparation : ' . implode(', ', $log), $log === array('prep@02 13:00', 'arrival@02 15:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-09 10:00', $merged, $context, 6);
check('Séjours enchaînés : ' . implode(', ', $log), $log === array('prep@02 09:00', 'arrival@02 15:00', 'departure@05 11:00', 'prep@05 11:05', 'arrival@05 15:00', 'departure@08 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-06 10:00', function ($now) use ($list) {
	if ($now % 1800 != 0) {
		return null;
	}
	return ($now >= ts('2027-01-05 00:00')) ? array() : $list;
}, $context);
check('Réservation retirée du flux le jour du départ : ' . implode(', ', $log), $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@05 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-06 10:00', function ($now) use ($list) {
	if ($now % 1800 != 0) {
		return null;
	}
	return ($now >= ts('2027-01-03 12:00') && $now < ts('2027-01-03 14:00')) ? array() : $list;
}, $context);
check('Flux vide passager pendant un séjour : ' . implode(', ', $log), $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@05 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-03 10:00', function ($now) use ($list) {
	if ($now % 1800 != 0) {
		return null;
	}
	return ($now >= ts('2027-01-02 13:00')) ? array() : $list;
}, $context);
check('Annulation après préparation : ' . implode(', ', $log), $log === array('prep@02 12:00', 'cancel@02 13:30'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-03 10:00', function ($now) use ($list) {
	if ($now % 1800 != 0) {
		return null;
	}
	return ($now == ts('2027-01-02 13:00')) ? array() : $list;
}, $context);
check('Flux vide une seule fois pendant la préparation : ' . implode(', ', $log), $log === array('prep@02 12:00', 'arrival@02 15:00'));

$renamed = $list;
$renamed[0]['key'] = 'bbb222@airbnb.com';
$renamed[0]['checkout'] = ts('2027-01-06 11:00');
$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-07 10:00', function ($now) use ($list, $renamed) {
	return ($now >= ts('2027-01-04 08:00')) ? $renamed : $list;
}, $context);
check('Séjour prolongé avec nouvel identifiant : ' . implode(', ', $log), $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@06 11:00'));

$extended = $list;
$extended[0]['checkout'] = ts('2027-01-07 11:00');
$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-08 10:00', function ($now) use ($list, $extended) {
	return ($now >= ts('2027-01-04 08:00')) ? $extended : $list;
}, $context);
check('Séjour prolongé, même identifiant : ' . implode(', ', $log), $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@07 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-03 10:00', function ($now) use ($list) {
	return ($now >= ts('2027-01-02 17:00')) ? $list : array();
}, $context);
check('Réservation de dernière minute : ' . implode(', ', $log), $log === array('prep@02 17:00', 'arrival@02 17:00'));

$moved = $list;
$moved[0]['checkin'] = ts('2027-01-04 15:00');
$moved[0]['checkout'] = ts('2027-01-06 11:00');
$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-07 10:00', function ($now) use ($list, $moved) {
	return ($now >= ts('2027-01-02 13:00')) ? $moved : $list;
}, $context);
check('Arrivée repoussée après la préparation : ' . implode(', ', $log), $log === array('prep@02 12:00', 'cancel@02 13:00', 'prep@04 12:00', 'arrival@04 15:00', 'departure@06 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-01 12:00', $list, $context);
$log = array_merge($log, simulate('2027-01-07 10:00', '2027-01-07 10:10', $list, $context));
check('Jeedom arrêté pendant tout le séjour : rien ne part (' . implode(', ', $log) . ')', $log === array());

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-03 10:00', $list, $context);
$log = array_merge($log, simulate('2027-01-07 10:00', '2027-01-07 10:10', $list, $context));
check('Jeedom arrêté au moment du départ : rattrapage (' . implode(', ', $log) . ')', $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@07 10:00'));

$context = context();
simulate('2027-01-01 10:00', '2027-01-20 10:00', $list, $context, 3, 3600);
check('Registre purgé après le séjour', count($context['registry']) == 0);

$triggers = array(
	trigger('eau', 'checkin', -360),
	trigger('bienvenue', 'checkin', 30),
	trigger('rappel', 'checkout', -120),
	trigger('menage', 'checkout', 30),
);

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-06 10:00', $list, $context, 3, 300, $triggers);
check('Déclencheurs libres, cycle complet : ' . implode(', ', $log), $log === array('eau@02 09:00', 'prep@02 12:00', 'arrival@02 15:00', 'bienvenue@02 15:30', 'rappel@05 09:00', 'departure@05 11:00', 'menage@05 11:30'));
check('Déclencheurs libres : échéances exposées', isset($context['stays_out']) && count($context['stays_out']) <= 1);

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-09 10:00', $merged, $context, 3, 300, array(trigger('eau', 'checkin', -360)));
check('Déclencheur avant arrivée reporté après le séjour précédent : ' . implode(', ', $log), $log === array('eau@02 09:00', 'prep@02 12:00', 'arrival@02 15:00', 'departure@05 11:00', 'eau@05 11:05', 'prep@05 12:00', 'arrival@05 15:00', 'departure@08 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-06 10:00', $list, $context, 3, 300, function ($now) {
	return ($now >= ts('2027-01-02 13:00')) ? array(trigger('eau', 'checkin', -360), trigger('menage', 'checkout', 30)) : array();
});
check('Déclencheur ajouté après son échéance : pas de rattrapage (' . implode(', ', $log) . ')', $log === array('prep@02 12:00', 'arrival@02 15:00', 'departure@05 11:00', 'menage@05 11:30'));

$context = context();
$log = simulate('2027-01-03 09:00', '2027-01-06 10:00', $list, $context, 3, 300, $triggers);
check('Déclencheurs libres, installation pendant un séjour : ' . implode(', ', $log), $log === array('rappel@05 09:00', 'departure@05 11:00', 'menage@05 11:30'));

$context = context();
$log = simulate('2027-01-02 13:00', '2027-01-02 16:00', $list, $context, 3, 300, $triggers);
check('Déclencheurs libres, installation juste avant une arrivée : ' . implode(', ', $log), $log === array('eau@02 13:00', 'prep@02 13:00', 'arrival@02 15:00', 'bienvenue@02 15:30'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-07 10:00', function ($now) use ($list, $moved) {
	return ($now >= ts('2027-01-02 13:00')) ? $moved : $list;
}, $context, 3, 300, array(trigger('eau', 'checkin', -360)));
check('Déclencheur rejoué quand l\'arrivée est repoussée : ' . implode(', ', $log), $log === array('eau@02 09:00', 'prep@02 12:00', 'cancel@02 13:00', 'eau@04 09:00', 'prep@04 12:00', 'arrival@04 15:00', 'departure@06 11:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-03 10:00', $list, $context, 3, 300, $triggers);
$log = array_merge($log, simulate('2027-01-07 10:00', '2027-01-07 10:10', $list, $context, 3, 300, $triggers));
check('Déclencheur après départ abandonné s\'il est trop en retard : ' . implode(', ', $log), $log === array('eau@02 09:00', 'prep@02 12:00', 'arrival@02 15:00', 'bienvenue@02 15:30', 'departure@07 10:00'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-06 10:00', function ($now) use ($list) {
	if ($now % 1800 != 0) {
		return null;
	}
	return ($now >= ts('2027-01-05 00:00')) ? array() : $list;
}, $context, 3, 300, $triggers);
check('Déclencheurs libres, réservation retirée du flux le jour du départ : ' . implode(', ', $log), $log === array('eau@02 09:00', 'prep@02 12:00', 'arrival@02 15:00', 'bienvenue@02 15:30', 'rappel@05 09:00', 'departure@05 11:00', 'menage@05 11:30'));

$context = context();
$log = simulate('2027-01-01 10:00', '2027-01-03 10:00', function ($now) use ($list) {
	if ($now % 1800 != 0) {
		return null;
	}
	return ($now >= ts('2027-01-02 13:00')) ? array() : $list;
}, $context, 3, 300, $triggers);
check('Déclencheurs libres, annulation après préparation : ' . implode(', ', $log), $log === array('eau@02 09:00', 'prep@02 12:00', 'cancel@02 13:30'));

echo "$checks vérifications, $failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
