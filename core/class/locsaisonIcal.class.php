<?php

class locsaisonIcal {

	public static function parse($_content, $_timezone) {
		if (!is_string($_content) || stripos($_content, 'BEGIN:VCALENDAR') === false) {
			throw new Exception('l\'adresse ne renvoie pas un calendrier iCal (est-ce bien le lien d\'export ?)');
		}
		$tz = new DateTimeZone($_timezone);
		$events = array();
		$current = null;
		$depth = 0;
		foreach (self::unfold($_content) as $line) {
			$upper = strtoupper($line);
			if ($upper === 'BEGIN:VEVENT') {
				$current = array();
				$depth = 0;
				continue;
			}
			if ($current === null) {
				continue;
			}
			if ($upper === 'END:VEVENT') {
				$event = self::buildEvent($current, $tz);
				if ($event !== null) {
					$events[] = $event;
				}
				$current = null;
				continue;
			}
			if (strpos($upper, 'BEGIN:') === 0) {
				$depth++;
				continue;
			}
			if (strpos($upper, 'END:') === 0) {
				$depth = max(0, $depth - 1);
				continue;
			}
			if ($depth > 0) {
				continue;
			}
			$pos = self::valueSeparator($line);
			if ($pos === false) {
				continue;
			}
			$parts = explode(';', substr($line, 0, $pos));
			$name = strtoupper(trim(array_shift($parts)));
			$params = array();
			foreach ($parts as $part) {
				$pair = explode('=', $part, 2);
				if (count($pair) == 2) {
					$params[strtoupper(trim($pair[0]))] = trim($pair[1], " \"");
				}
			}
			if (!isset($current[$name])) {
				$current[$name] = array('value' => substr($line, $pos + 1), 'params' => $params);
			}
		}
		return $events;
	}

	private static function unfold($_content) {
		$content = str_replace(array("\r\n", "\r"), "\n", $_content);
		$content = preg_replace('/\n[ \t]/', '', $content);
		$lines = array();
		foreach (explode("\n", $content) as $line) {
			$line = rtrim($line);
			if ($line !== '') {
				$lines[] = $line;
			}
		}
		return $lines;
	}

	private static function valueSeparator($_line) {
		$inQuotes = false;
		$length = strlen($_line);
		for ($i = 0; $i < $length; $i++) {
			$char = $_line[$i];
			if ($char === '"') {
				$inQuotes = !$inQuotes;
			} elseif ($char === ':' && !$inQuotes) {
				return $i;
			}
		}
		return false;
	}

	private static function buildEvent(array $_props, DateTimeZone $_tz) {
		if (!isset($_props['DTSTART'])) {
			return null;
		}
		if (isset($_props['STATUS']) && strtoupper(trim($_props['STATUS']['value'])) === 'CANCELLED') {
			return null;
		}
		$start = self::parseDate($_props['DTSTART'], $_tz);
		if ($start === null) {
			return null;
		}
		$end = isset($_props['DTEND']) ? self::parseDate($_props['DTEND'], $_tz) : null;
		if ($end === null) {
			$end = $start;
			if ($start['allDay']) {
				$next = new DateTime($start['date'], $_tz);
				$next->modify('+1 day');
				$end['date'] = $next->format('Y-m-d');
			}
		}
		$allDay = $start['allDay'] && $end['allDay'];
		return array(
			'uid' => isset($_props['UID']) ? trim($_props['UID']['value']) : '',
			'summary' => isset($_props['SUMMARY']) ? self::text($_props['SUMMARY']['value']) : '',
			'description' => isset($_props['DESCRIPTION']) ? self::text($_props['DESCRIPTION']['value']) : '',
			'allDay' => $allDay,
			'startDate' => $start['date'],
			'endDate' => $end['date'],
			'startTs' => $allDay ? null : self::toTimestamp($start, $_tz),
			'endTs' => $allDay ? null : self::toTimestamp($end, $_tz),
		);
	}

	private static function parseDate(array $_prop, DateTimeZone $_tz) {
		$value = trim($_prop['value']);
		if (!preg_match('/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})?(Z)?)?$/i', $value, $m)) {
			return null;
		}
		if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
			return null;
		}
		$date = $m[1] . '-' . $m[2] . '-' . $m[3];
		if (!isset($m[4]) || $m[4] === '') {
			return array('allDay' => true, 'date' => $date, 'ts' => null);
		}
		$tz = $_tz;
		if (!empty($m[7])) {
			$tz = new DateTimeZone('UTC');
		} elseif (!empty($_prop['params']['TZID'])) {
			try {
				$tz = new DateTimeZone($_prop['params']['TZID']);
			} catch (Exception $e) {
				$tz = $_tz;
			}
		}
		$seconds = (isset($m[6]) && $m[6] !== '') ? $m[6] : '00';
		$dateTime = new DateTime($date . ' ' . $m[4] . ':' . $m[5] . ':' . $seconds, $tz);
		$local = clone $dateTime;
		$local->setTimezone($_tz);
		return array('allDay' => false, 'date' => $local->format('Y-m-d'), 'ts' => $dateTime->getTimestamp());
	}

	private static function toTimestamp(array $_date, DateTimeZone $_tz) {
		if ($_date['ts'] !== null) {
			return $_date['ts'];
		}
		$dateTime = new DateTime($_date['date'] . ' 00:00:00', $_tz);
		return $dateTime->getTimestamp();
	}

	private static function text($_value) {
		$value = str_replace(array('\\n', '\\N'), "\n", $_value);
		$value = str_replace(array('\\,', '\\;', '\\\\'), array(',', ';', '\\'), $value);
		return trim($value);
	}
}
