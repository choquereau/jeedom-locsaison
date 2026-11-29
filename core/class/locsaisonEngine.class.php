<?php

class locsaisonEngine {

	const PURGE_DELAY = 172800;
	const CANCEL_CONFIRMATIONS = 2;
	const MAX_AFTER_CHECKOUT = 86400;
	const MAX_LATENESS = 43200;

	public static function buildStays(array $_calendars, array $_config, $_now) {
		$tz = new DateTimeZone($_config['timezone']);
		$stays = array();
		$slots = array();
		$keys = array();
		foreach ($_calendars as $events) {
			foreach ($events as $event) {
				if (self::isIgnored($event['summary'], $_config['ignoreKeywords'])) {
					continue;
				}
				if ($event['allDay']) {
					$checkin = self::localTimestamp($event['startDate'], $_config['checkinTime'], $tz);
					$checkout = self::localTimestamp($event['endDate'], $_config['checkoutTime'], $tz);
				} else {
					$checkin = (int) $event['startTs'];
					$checkout = (int) $event['endTs'];
				}
				if ($checkout <= $checkin || $checkout < $_now - self::PURGE_DELAY) {
					continue;
				}
				$slot = $checkin . '-' . $checkout;
				if (isset($slots[$slot])) {
					continue;
				}
				$slots[$slot] = true;
				$key = ($event['uid'] !== '') ? $event['uid'] : $slot;
				if (isset($keys[$key])) {
					$key .= '|' . $slot;
				}
				$keys[$key] = true;
				$from = new DateTime($event['startDate'], $tz);
				$to = new DateTime($event['endDate'], $tz);
				$stays[] = array(
					'key' => $key,
					'summary' => $event['summary'],
					'checkin' => $checkin,
					'checkout' => $checkout,
					'nights' => (int) $from->diff($to)->days,
					'code' => self::extract('/reservations\/details\/([A-Za-z0-9]+)/', $event['description']),
					'phone4' => self::extract('/Last 4 Digits\)?\s*:\s*(\d{4})/i', $event['description']),
				);
			}
		}
		usort($stays, array('locsaisonEngine', 'compareStays'));
		return $stays;
	}

	public static function tick(array $_stays, array $_registry, $_now, array $_options) {
		$prepSeconds = (int) round(max(0, (float) $_options['prepHours']) * 3600);
		$initialized = !empty($_options['initialized']);
		$feedFresh = !empty($_options['feedFresh']);
		$tz = new DateTimeZone($_options['timezone']);
		$triggers = (isset($_options['triggers']) && is_array($_options['triggers'])) ? $_options['triggers'] : array();
		$knownTriggers = (isset($_options['knownTriggers']) && is_array($_options['knownTriggers'])) ? $_options['knownTriggers'] : null;
		$fire = array();

		$feed = array();
		foreach ($_stays as $stay) {
			$feed[$stay['key']] = $stay;
		}

		$registry = array();
		$absent = array();
		foreach ($_registry as $key => $entry) {
			if (!is_array($entry) || !isset($entry['stay']['checkout'])) {
				continue;
			}
			$entry += array('prep' => 0, 'arrival' => 0, 'departure' => 0, 'missing' => 0, 'custom' => array());
			if (!is_array($entry['custom'])) {
				$entry['custom'] = array();
			}
			if ($entry['departure'] && $entry['stay']['checkout'] + self::PURGE_DELAY <= $_now) {
				continue;
			}
			if (isset($feed[$key])) {
				$entry['stay'] = $feed[$key];
				$entry['missing'] = 0;
				$registry[$key] = $entry;
			} else {
				$absent[$key] = $entry;
			}
		}

		$ghosts = array();
		foreach ($absent as $key => $entry) {
			if ($entry['departure']) {
				$registry[$key] = $entry;
				if (count($triggers) > 0 && $entry['stay']['checkout'] + self::MAX_AFTER_CHECKOUT + self::MAX_LATENESS > $_now) {
					$ghosts[$key] = $entry['stay'];
				}
				continue;
			}
			if ($entry['arrival']) {
				$heir = null;
				foreach ($feed as $feedKey => $stay) {
					if ($stay['checkin'] <= $_now && $_now < $stay['checkout'] && empty($registry[$feedKey]['arrival'])) {
						$heir = $feedKey;
						break;
					}
				}
				if ($heir !== null) {
					$registry[$heir] = array(
						'stay' => $feed[$heir],
						'prep' => $entry['prep'] ? $entry['prep'] : $entry['arrival'],
						'arrival' => $entry['arrival'],
						'departure' => 0,
						'missing' => 0,
						'custom' => $entry['custom'],
					);
					continue;
				}
				$registry[$key] = $entry;
				$ghosts[$key] = $entry['stay'];
				continue;
			}
			if ($entry['prep']) {
				if ($feedFresh) {
					$entry['missing']++;
				}
				if ($entry['missing'] >= self::CANCEL_CONFIRMATIONS || $entry['stay']['checkout'] <= $_now) {
					$fire[] = array('type' => 'cancel', 'ts' => 0, 'stay' => $entry['stay']);
					continue;
				}
				$registry[$key] = $entry;
				$ghosts[$key] = $entry['stay'];
			}
		}

		$effective = array_values($feed);
		foreach ($ghosts as $stay) {
			$effective[] = $stay;
		}
		usort($effective, array('locsaisonEngine', 'compareStays'));

		$previousCheckout = null;
		foreach ($effective as $index => $stay) {
			$prepTs = $stay['checkin'] - $prepSeconds;
			if ($previousCheckout !== null && $previousCheckout >= $prepTs) {
				$prepTs = min($stay['checkin'], $previousCheckout + 60);
			}
			$effective[$index]['prepTs'] = $prepTs;
			$effective[$index]['ghost'] = isset($ghosts[$stay['key']]);
			$effective[$index]['customDue'] = array();
			foreach ($triggers as $trigger) {
				$due = (($trigger['reference'] == 'checkout') ? $stay['checkout'] : $stay['checkin']) + (int) $trigger['offset'];
				if ($trigger['reference'] == 'checkin' && $trigger['offset'] < 0 && $previousCheckout !== null && $previousCheckout >= $due) {
					$due = min($stay['checkin'], $previousCheckout + 60);
				}
				$effective[$index]['customDue'][$trigger['id']] = $due;
			}
			$previousCheckout = ($previousCheckout === null) ? $stay['checkout'] : max($previousCheckout, $stay['checkout']);
		}

		foreach ($effective as $stay) {
			$key = $stay['key'];
			$known = isset($registry[$key]);
			$entry = $known ? $registry[$key] : array('stay' => self::snapshot($stay), 'prep' => 0, 'arrival' => 0, 'departure' => 0, 'missing' => 0, 'custom' => array());
			$changed = false;
			if ($_now >= $stay['checkout']) {
				if (($entry['prep'] || $entry['arrival']) && !$entry['departure']) {
					$fire[] = array('type' => 'departure', 'ts' => $stay['checkout'], 'stay' => self::snapshot($stay));
					$entry['departure'] = $_now;
					$changed = true;
				}
			} elseif (!$stay['ghost']) {
				if ($entry['prep'] && !$entry['arrival'] && $_now < $stay['prepTs']) {
					$fire[] = array('type' => 'cancel', 'ts' => 0, 'stay' => self::snapshot($stay));
					$entry['prep'] = 0;
					$changed = true;
				}
				if (!$entry['prep'] && !$entry['arrival'] && $_now >= $stay['prepTs']) {
					$fire[] = array('type' => 'prep', 'ts' => $stay['prepTs'], 'stay' => self::snapshot($stay));
					$entry['prep'] = $_now;
					$changed = true;
				}
				if (!$entry['arrival'] && $_now >= $stay['checkin']) {
					$fire[] = array('type' => 'arrival', 'ts' => $stay['checkin'], 'stay' => self::snapshot($stay));
					$entry['arrival'] = $_now;
					$changed = true;
				}
			}
			foreach ($triggers as $trigger) {
				$id = $trigger['id'];
				$due = $stay['customDue'][$id];
				$beforeArrival = ($trigger['reference'] == 'checkin' && $trigger['offset'] < 0);
				$afterDeparture = ($trigger['reference'] == 'checkout' && $trigger['offset'] >= 0);
				if (!empty($entry['custom'][$id]) && $beforeArrival && !$entry['arrival'] && !$stay['ghost'] && $_now < $due) {
					unset($entry['custom'][$id]);
					$changed = true;
				}
				if (!empty($entry['custom'][$id]) || $_now < $due) {
					continue;
				}
				$emit = true;
				if ($afterDeparture) {
					if (!$entry['prep'] && !$entry['arrival']) {
						continue;
					}
					if ($_now - $due > self::MAX_LATENESS) {
						$emit = false;
					}
				} else {
					if ($_now >= $stay['checkout'] || ($stay['ghost'] && !$entry['arrival'])) {
						continue;
					}
				}
				if (!$initialized) {
					$emit = $emit && $beforeArrival && $stay['checkin'] > $_now;
				} elseif ($knownTriggers !== null && !in_array($id, $knownTriggers)) {
					$emit = false;
				}
				$entry['custom'][$id] = $_now;
				$changed = true;
				if ($emit) {
					$fire[] = array('type' => 'custom', 'trigger' => $id, 'ts' => $due, 'stay' => self::snapshot($stay));
				}
			}
			if ($known || $changed) {
				$registry[$key] = $entry;
			}
		}

		if (!$initialized) {
			$kept = array();
			foreach ($fire as $event) {
				if ($event['type'] == 'custom' || ($event['type'] == 'prep' && $event['stay']['checkin'] > $_now)) {
					$kept[] = $event;
				}
			}
			$fire = $kept;
		}
		usort($fire, array('locsaisonEngine', 'compareEvents'));

		$known = array();
		foreach ($triggers as $trigger) {
			$known[] = $trigger['id'];
		}

		return array(
			'registry' => $registry,
			'knownTriggers' => $known,
			'fire' => $fire,
			'stays' => $effective,
			'state' => self::state($effective, $_now, $tz),
		);
	}

	private static function state(array $_stays, $_now, DateTimeZone $_tz) {
		$current = null;
		$next = null;
		$checkinToday = false;
		$checkoutToday = false;
		$today = self::localDate($_now, $_tz);
		foreach ($_stays as $stay) {
			if ($stay['checkin'] <= $_now && $_now < $stay['checkout']) {
				if ($current === null) {
					$current = $stay;
				}
			} elseif ($stay['checkin'] > $_now && $next === null) {
				$next = $stay;
			}
			if (self::localDate($stay['checkin'], $_tz) === $today) {
				$checkinToday = true;
			}
			if (self::localDate($stay['checkout'], $_tz) === $today) {
				$checkoutToday = true;
			}
		}
		$phase = 'libre';
		if ($current !== null) {
			$phase = 'occupe';
		} elseif ($next !== null && $_now >= $next['prepTs']) {
			$phase = 'preparation';
		}
		return array(
			'phase' => $phase,
			'current' => $current,
			'next' => $next,
			'reference' => ($current !== null) ? $current : $next,
			'hoursBefore' => ($next !== null) ? round(($next['checkin'] - $_now) / 3600, 1) : -1,
			'checkinToday' => $checkinToday,
			'checkoutToday' => $checkoutToday,
		);
	}

	private static function snapshot(array $_stay) {
		unset($_stay['prepTs'], $_stay['ghost'], $_stay['customDue']);
		return $_stay;
	}

	public static function isIgnored($_summary, array $_keywords) {
		foreach ($_keywords as $keyword) {
			if ($keyword !== '' && stripos($_summary, $keyword) !== false) {
				return true;
			}
		}
		return false;
	}

	private static function localTimestamp($_date, $_time, DateTimeZone $_tz) {
		$dateTime = new DateTime($_date . ' ' . $_time . ':00', $_tz);
		return $dateTime->getTimestamp();
	}

	private static function localDate($_timestamp, DateTimeZone $_tz) {
		$dateTime = new DateTime('@' . (int) $_timestamp);
		$dateTime->setTimezone($_tz);
		return $dateTime->format('Y-m-d');
	}

	private static function extract($_pattern, $_text) {
		return preg_match($_pattern, $_text, $m) ? $m[1] : '';
	}

	private static function compareStays($_a, $_b) {
		if ($_a['checkin'] == $_b['checkin']) {
			return $_a['checkout'] <=> $_b['checkout'];
		}
		return $_a['checkin'] <=> $_b['checkin'];
	}

	private static function compareEvents($_a, $_b) {
		$rank = array('cancel' => 0, 'departure' => 1, 'prep' => 2, 'arrival' => 3, 'custom' => 4);
		if ($_a['ts'] == $_b['ts']) {
			return $rank[$_a['type']] <=> $rank[$_b['type']];
		}
		return $_a['ts'] <=> $_b['ts'];
	}
}
