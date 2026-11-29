<?php

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/locsaisonIcal.class.php';
require_once __DIR__ . '/locsaisonEngine.class.php';

class locsaison extends eqLogic {

	const DATE_FORMAT = 'd/m/Y H:i';

	public static function cron() {
		foreach (self::byType(__CLASS__, true) as $eqLogic) {
			try {
				$eqLogic->tick(false);
			} catch (Throwable $e) {
				log::add(__CLASS__, 'error', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
			}
		}
	}

	public static function dataPath() {
		return realpath(__DIR__ . '/../..') . '/data';
	}

	public static function writeDemoCalendar($_arrivalMinutes, $_durationMinutes) {
		$arrival = max(1, (int) $_arrivalMinutes);
		$duration = max(1, (int) $_durationMinutes);
		$start = time() + $arrival * 60;
		$end = $start + $duration * 60;
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//locsaison//demo//FR',
			'BEGIN:VEVENT',
			'UID:demo-' . $start . '@locsaison',
			'DTSTART:' . gmdate('Ymd\THis\Z', $start),
			'DTEND:' . gmdate('Ymd\THis\Z', $end),
			'SUMMARY:Reserved',
			'DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/details/HMDEMO0001\nPhone Number (Last 4 Digits): 1234',
			'END:VEVENT',
			'END:VCALENDAR',
		);
		$dir = self::dataPath();
		if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
			throw new Exception(__('Impossible de créer le dossier data du plugin', __FILE__));
		}
		if (file_put_contents($dir . '/demo.ics', implode("\r\n", $lines) . "\r\n") === false) {
			throw new Exception(__('Impossible d\'écrire data/demo.ics (droits du dossier ?)', __FILE__));
		}
		return array(
			'file' => 'demo.ics',
			'checkin' => date(self::DATE_FORMAT, $start),
			'checkout' => date(self::DATE_FORMAT, $end),
		);
	}

	private static function commandDefinitions() {
		return array(
			'phase' => array('name' => __('Phase', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 1),
			'occupied' => array('name' => __('Occupé', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 1),
			'preparation' => array('name' => __('Préparation', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'next_checkin' => array('name' => __('Prochaine arrivée', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 1),
			'next_checkout' => array('name' => __('Prochain départ', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 1),
			'hours_before_checkin' => array('name' => __('Heures avant arrivée', __FILE__), 'type' => 'info', 'subType' => 'numeric', 'unit' => 'h', 'visible' => 0),
			'nights' => array('name' => __('Nuits', __FILE__), 'type' => 'info', 'subType' => 'numeric', 'visible' => 1),
			'checkin_today' => array('name' => __('Arrivée aujourd\'hui', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'checkout_today' => array('name' => __('Départ aujourd\'hui', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'summary' => array('name' => __('Réservation', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'reservation_code' => array('name' => __('Code réservation', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'phone_last4' => array('name' => __('Téléphone (4 derniers chiffres)', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'last_sync' => array('name' => __('Dernière synchronisation', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'sync_ok' => array('name' => __('Synchronisation OK', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'sync_stale' => array('name' => __('Calendrier non lu', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'refresh' => array('name' => __('Rafraîchir', __FILE__), 'type' => 'action', 'subType' => 'other', 'visible' => 1),
		);
	}

	private static function splitList($_value, $_pattern) {
		$items = array();
		foreach (preg_split($_pattern, (string) $_value) as $item) {
			$item = trim($item);
			if ($item !== '') {
				$items[] = $item;
			}
		}
		return $items;
	}

	private static function normalizeTime($_value, $_default) {
		if (preg_match('/^(\d{1,2})[:hH](\d{2})$/', trim((string) $_value), $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
			return sprintf('%02d:%02d', $m[1], $m[2]);
		}
		return $_default;
	}

	private static function actionLists() {
		return array(
			'prep' => 'actionPreArrival',
			'arrival' => 'actionArrival',
			'departure' => 'actionDeparture',
			'cancel' => 'actionDeparture',
			'alert' => 'actionSyncAlert',
		);
	}

	private static function triggerMoments() {
		return array(
			'before_checkin' => array('checkin', -1, __('avant l\'arrivée', __FILE__)),
			'after_checkin' => array('checkin', 1, __('après l\'arrivée', __FILE__)),
			'before_checkout' => array('checkout', -1, __('avant le départ', __FILE__)),
			'after_checkout' => array('checkout', 1, __('après le départ', __FILE__)),
		);
	}

	private static function sanitizeTriggers($_triggers) {
		$units = array('min' => 60, 'h' => 3600, 'd' => 86400);
		$moments = self::triggerMoments();
		$clean = array();
		$ids = array();
		if (!is_array($_triggers)) {
			return $clean;
		}
		foreach ($_triggers as $trigger) {
			if (!is_array($trigger)) {
				continue;
			}
			$id = isset($trigger['id']) ? preg_replace('/[^A-Za-z0-9]/', '', (string) $trigger['id']) : '';
			if ($id === '' || isset($ids[$id])) {
				$id = 't' . substr(md5(uniqid('', true)), 0, 10);
			}
			$ids[$id] = true;
			$unit = (isset($trigger['unit']) && isset($units[$trigger['unit']])) ? $trigger['unit'] : 'h';
			$moment = (isset($trigger['moment']) && isset($moments[$trigger['moment']])) ? $trigger['moment'] : 'before_checkin';
			$delay = str_replace(',', '.', isset($trigger['delay']) ? (string) $trigger['delay'] : '0');
			$delay = is_numeric($delay) ? max(0, (float) $delay) : 0;
			if ($moment == 'after_checkout' && $delay * $units[$unit] > locsaisonEngine::MAX_AFTER_CHECKOUT) {
				$delay = 24;
				$unit = 'h';
			}
			$name = trim(isset($trigger['name']) ? (string) $trigger['name'] : '');
			$clean[] = array(
				'id' => $id,
				'name' => ($name !== '') ? $name : __('Déclencheur', __FILE__) . ' ' . (count($clean) + 1),
				'delay' => $delay,
				'unit' => $unit,
				'moment' => $moment,
				'actions' => (isset($trigger['actions']) && is_array($trigger['actions'])) ? array_values($trigger['actions']) : array(),
			);
		}
		return $clean;
	}

	private static function sourceLabel($_source) {
		if (preg_match('#^https?://#i', $_source)) {
			$host = parse_url($_source, PHP_URL_HOST);
			return ($host != '') ? preg_replace('/^www\./i', '', $host) : __('adresse invalide', __FILE__);
		}
		return basename($_source);
	}

	private static function download($_source) {
		if (!preg_match('#^https?://#i', $_source)) {
			$path = self::dataPath() . '/' . basename($_source);
			if (!is_file($path)) {
				throw new Exception(__('ce n\'est pas une adresse http(s) et aucun fichier de ce nom n\'existe dans le dossier data du plugin', __FILE__));
			}
			return file_get_contents($path);
		}
		$curl = curl_init($_source);
		curl_setopt_array($curl, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; Jeedom locsaison)',
		));
		if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP')) {
			curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
			curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
		}
		$content = curl_exec($curl);
		$error = curl_error($curl);
		$code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);
		if ($content === false) {
			throw new Exception(__('site injoignable depuis Jeedom', __FILE__) . ' (' . $error . ')');
		}
		if (in_array($code, array(401, 403, 404, 410))) {
			throw new Exception(__('lien refusé par le site', __FILE__) . ' (HTTP ' . $code . ') : ' . __('il a peut-être été régénéré ou supprimé, recopiez le lien d\'export', __FILE__));
		}
		if ($code == 429) {
			throw new Exception(__('trop de lectures rapprochées, le site demande d\'attendre', __FILE__) . ' (HTTP 429)');
		}
		if ($code >= 500) {
			throw new Exception(__('le site de réservation est momentanément indisponible', __FILE__) . ' (HTTP ' . $code . ')');
		}
		if ($code != 200) {
			throw new Exception(__('réponse inattendue du site', __FILE__) . ' (HTTP ' . $code . ')');
		}
		return $content;
	}

	private static function readSources(array $_sources, $_timezone) {
		$reports = array();
		foreach ($_sources as $source) {
			$report = array('label' => self::sourceLabel($source), 'ok' => true, 'events' => array(), 'error' => '');
			try {
				$report['events'] = locsaisonIcal::parse(self::download($source), $_timezone);
			} catch (Exception $e) {
				$report['ok'] = false;
				$report['error'] = ($e->getCode() == locsaisonIcal::ERROR_NOT_ICAL) ? __('l\'adresse ne renvoie pas un calendrier iCal (est-ce bien le lien d\'export ?)', __FILE__) : $e->getMessage();
			}
			$reports[] = $report;
		}
		return $reports;
	}

	private static function formatStays(array $_stays, $_now) {
		$rows = array();
		foreach ($_stays as $stay) {
			$status = __('À venir', __FILE__);
			if ($_now >= $stay['checkout']) {
				$status = __('Terminé', __FILE__);
			} elseif ($_now >= $stay['checkin']) {
				$status = __('En cours', __FILE__);
			} elseif ($_now >= $stay['prepTs']) {
				$status = __('Préparation', __FILE__);
			}
			$rows[] = array(
				'checkin' => date(self::DATE_FORMAT, $stay['checkin']),
				'checkout' => date(self::DATE_FORMAT, $stay['checkout']),
				'preparation' => date(self::DATE_FORMAT, $stay['prepTs']),
				'nights' => $stay['nights'],
				'summary' => $stay['summary'],
				'code' => $stay['code'],
				'status' => $status,
			);
		}
		return $rows;
	}

	private static function relativeDelay($_seconds) {
		if ($_seconds < 3600) {
			return __('dans', __FILE__) . ' ' . max(1, (int) round($_seconds / 60)) . ' min';
		}
		if ($_seconds < 172800) {
			return __('dans', __FILE__) . ' ' . (int) round($_seconds / 3600) . ' h';
		}
		return __('dans', __FILE__) . ' ' . (int) round($_seconds / 86400) . ' j';
	}

	public static function previewSources($_sources, array $_settings) {
		$sources = self::splitList($_sources, '/[\r\n]+/');
		if (count($sources) == 0) {
			throw new Exception(__('Saisissez au moins une adresse iCal', __FILE__));
		}
		$now = time();
		$timezone = date_default_timezone_get();
		$keywords = self::splitList(isset($_settings['ignoreKeywords']) ? $_settings['ignoreKeywords'] : '', '/;/');
		$reports = self::readSources($sources, $timezone);
		$summary = array();
		$calendars = array();
		$ok = true;
		foreach ($reports as $report) {
			$ignored = 0;
			foreach ($report['events'] as $event) {
				if (locsaisonEngine::isIgnored($event['summary'], $keywords)) {
					$ignored++;
				}
			}
			$summary[] = array(
				'label' => $report['label'],
				'ok' => $report['ok'],
				'error' => $report['error'],
				'events' => count($report['events']),
				'ignored' => $ignored,
			);
			$calendars[] = $report['events'];
			$ok = $ok && $report['ok'];
		}
		$rows = array();
		if ($ok) {
			$hours = str_replace(',', '.', (string) (isset($_settings['preArrivalHours']) ? $_settings['preArrivalHours'] : 3));
			$stays = locsaisonEngine::buildStays($calendars, array(
				'timezone' => $timezone,
				'checkinTime' => self::normalizeTime(isset($_settings['checkinTime']) ? $_settings['checkinTime'] : '', '15:00'),
				'checkoutTime' => self::normalizeTime(isset($_settings['checkoutTime']) ? $_settings['checkoutTime'] : '', '11:00'),
				'ignoreKeywords' => $keywords,
			), $now);
			$result = locsaisonEngine::tick($stays, array(), $now, array(
				'prepHours' => is_numeric($hours) ? (float) $hours : 3,
				'initialized' => true,
				'feedFresh' => false,
				'timezone' => $timezone,
			));
			$rows = self::formatStays($result['stays'], $now);
		}
		return array('ok' => $ok, 'sources' => $summary, 'stays' => $rows);
	}

	public static function health() {
		$results = array();
		foreach (self::byType(__CLASS__, true) as $eqLogic) {
			$last = (int) $eqLogic->getCache('lastSyncOk', 0);
			$stale = ((int) $eqLogic->getCache('stale', 0) == 1);
			$configured = (count(self::splitList($eqLogic->getConfiguration('icalUrls'), '/[\r\n]+/')) > 0);
			$result = ($last > 0) ? __('Lu le', __FILE__) . ' ' . date(self::DATE_FORMAT, $last) : __('Jamais lu', __FILE__);
			$advice = '';
			if (!$configured) {
				$result = __('Aucune adresse iCal', __FILE__);
				$advice = __('Renseignez une adresse iCal dans le logement', __FILE__);
			} elseif ($stale || $last == 0) {
				$advice = __('Ouvrez le logement et utilisez Tester les liens pour voir l\'erreur', __FILE__);
			}
			$results[] = array(
				'test' => __('Calendrier', __FILE__) . ' ' . $eqLogic->getName(),
				'result' => $result,
				'advice' => $advice,
				'state' => ($configured && $last > 0 && !$stale),
			);
		}
		return $results;
	}

	public function preInsert() {
		$this->setIsEnable(1);
		$this->setIsVisible(1);
		$defaults = array(
			'checkinTime' => '15:00',
			'checkoutTime' => '11:00',
			'preArrivalHours' => 3,
			'ignoreKeywords' => 'Airbnb (Not available)',
		);
		foreach ($defaults as $key => $value) {
			if ($this->getConfiguration($key, '') === '') {
				$this->setConfiguration($key, $value);
			}
		}
	}

	public function preSave() {
		$this->setConfiguration('checkinTime', self::normalizeTime($this->getConfiguration('checkinTime'), '15:00'));
		$this->setConfiguration('checkoutTime', self::normalizeTime($this->getConfiguration('checkoutTime'), '11:00'));
		$hours = str_replace(',', '.', (string) $this->getConfiguration('preArrivalHours', 3));
		$this->setConfiguration('preArrivalHours', is_numeric($hours) ? max(0, (float) $hours) : 3);
		$this->setConfiguration('triggers', self::sanitizeTriggers($this->getConfiguration('triggers', array())));
	}

	private function triggers() {
		$units = array('min' => 60, 'h' => 3600, 'd' => 86400);
		$moments = self::triggerMoments();
		$list = array();
		foreach (self::sanitizeTriggers($this->getConfiguration('triggers', array())) as $trigger) {
			$moment = $moments[$trigger['moment']];
			$trigger['reference'] = $moment[0];
			$trigger['offset'] = (int) round($moment[1] * $trigger['delay'] * $units[$trigger['unit']]);
			$trigger['label'] = rtrim(rtrim(number_format($trigger['delay'], 2, ',', ''), '0'), ',') . ' ' . $trigger['unit'] . ' ' . $moment[2];
			$list[$trigger['id']] = $trigger;
		}
		return $list;
	}

	public function postSave() {
		$order = 0;
		foreach (self::commandDefinitions() as $logicalId => $definition) {
			$cmd = $this->getCmd(null, $logicalId);
			if (!is_object($cmd)) {
				$cmd = new locsaisonCmd();
				$cmd->setLogicalId($logicalId);
				$cmd->setEqLogic_id($this->getId());
				$cmd->setName($definition['name']);
				$cmd->setType($definition['type']);
				$cmd->setSubType($definition['subType']);
				$cmd->setIsVisible($definition['visible']);
				$cmd->setIsHistorized(0);
				$cmd->setOrder($order);
				if (isset($definition['unit'])) {
					$cmd->setUnite($definition['unit']);
				}
				$cmd->save();
			}
			$order++;
		}
		if ($this->getIsEnable() != 1) {
			return;
		}
		try {
			$this->tick(true);
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', $this->getHumanName() . ' : ' . $e->getMessage());
		}
	}

	public function tick($_forceSync = false) {
		if ($this->getIsEnable() != 1) {
			return;
		}
		$now = time();
		$synced = $this->synchronize($_forceSync, $now);
		$this->checkStale($now);
		$stays = $this->getCache('stays', null);
		if (!is_array($stays)) {
			return;
		}
		$result = $this->evaluate($stays, $now, $synced);
		$this->setCache('registry', $result['registry']);
		$this->setCache('knownTriggers', $result['knownTriggers']);
		$this->setCache('initialized', 1);
		$this->publish($result['state'], $_forceSync);
		foreach ($result['fire'] as $event) {
			$this->runEvent($event);
		}
	}

	public function upcomingStays() {
		$stays = $this->getCache('stays', null);
		if (!is_array($stays)) {
			return array();
		}
		$now = time();
		$result = $this->evaluate($stays, $now, false);
		$rows = self::formatStays($result['stays'], $now);
		$triggers = $this->triggers();
		$registry = $this->getCache('registry', array());
		foreach ($result['stays'] as $index => $stay) {
			$planned = array();
			foreach ($stay['customDue'] as $id => $due) {
				if (!isset($triggers[$id])) {
					continue;
				}
				$planned[] = array(
					'name' => $triggers[$id]['name'],
					'when' => date(self::DATE_FORMAT, $due),
					'done' => (is_array($registry) && !empty($registry[$stay['key']]['custom'][$id])),
					'ts' => $due,
				);
			}
			usort($planned, function ($_a, $_b) {
				return $_a['ts'] <=> $_b['ts'];
			});
			$rows[$index]['triggers'] = $planned;
		}
		return $rows;
	}

	public function testActions($_type, $_actions = null, $_label = '') {
		$lists = self::actionLists();
		if ($_type == 'custom' && is_array($_actions)) {
			$lists['custom'] = 'triggers';
		}
		if (!isset($lists[$_type]) || $_type == 'cancel') {
			throw new Exception(__('Type d\'actions inconnu', __FILE__) . ' : ' . $_type);
		}
		$actions = is_array($_actions) ? jeedom::fromHumanReadable($_actions) : $this->getConfiguration($lists[$_type], array());
		$stay = null;
		$stays = $this->getCache('stays', null);
		if (is_array($stays)) {
			$result = $this->evaluate($stays, time(), false);
			$stay = $result['state']['reference'];
		}
		$fictitious = ($stay === null);
		if ($fictitious) {
			$checkin = strtotime('tomorrow ' . $this->getConfiguration('checkinTime', '15:00'));
			$stay = array(
				'summary' => __('Réservation d\'exemple', __FILE__),
				'checkin' => $checkin,
				'checkout' => strtotime(date('Y-m-d', $checkin + 3 * 86400) . ' ' . $this->getConfiguration('checkoutTime', '11:00')),
				'nights' => 3,
				'code' => 'HMEXEMPLE',
				'phone4' => '0000',
			);
		}
		$errors = array();
		$tags = $this->tagsFor($stay);
		$tags['#declencheur#'] = (string) $_label;
		$executed = $this->executeActions($actions, $tags, $errors);
		log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . __('test manuel des actions', __FILE__) . ' ' . $lists[$_type] . ' (' . $executed . ')');
		return array(
			'executed' => $executed,
			'errors' => $errors,
			'fictitious' => $fictitious,
			'stay' => date(self::DATE_FORMAT, $stay['checkin']) . ' → ' . date(self::DATE_FORMAT, $stay['checkout']),
		);
	}

	public function toHtml($_version = 'dashboard') {
		$replace = $this->preToHtml($_version);
		if (!is_array($replace)) {
			return $replace;
		}
		$version = jeedom::versionAlias($_version);
		$template = getTemplate('core', $version, 'locsaison', __CLASS__);
		if ($template == '') {
			return parent::toHtml($_version);
		}
		$now = time();
		$state = $this->getCache('widgetState', null);
		$labels = array(
			'libre' => array(__('Libre', __FILE__), 'label-info'),
			'preparation' => array(__('Préparation', __FILE__), 'label-warning'),
			'occupe' => array(__('Occupé', __FILE__), 'label-success'),
		);
		$phase = (is_array($state) && isset($labels[$state['phase']])) ? $state['phase'] : 'libre';
		$lines = array();
		if (!is_array($state)) {
			$lines[] = __('Calendrier pas encore lu', __FILE__);
		} elseif ($phase == 'occupe') {
			$lines[] = __('Départ', __FILE__) . ' <strong>' . date('d/m H:i', $state['currentCheckout']) . '</strong> <span class="locsaisonDelay">' . self::relativeDelay($state['currentCheckout'] - $now) . '</span>';
			if ($state['nextCheckin'] > 0) {
				$lines[] = __('Puis arrivée', __FILE__) . ' <strong>' . date('d/m H:i', $state['nextCheckin']) . '</strong>';
			}
		} elseif ($state['nextCheckin'] > 0) {
			$lines[] = __('Arrivée', __FILE__) . ' <strong>' . date('d/m H:i', $state['nextCheckin']) . '</strong> <span class="locsaisonDelay">' . self::relativeDelay($state['nextCheckin'] - $now) . '</span>';
			$lines[] = __('Départ', __FILE__) . ' <strong>' . date('d/m H:i', $state['nextCheckout']) . '</strong> <span class="locsaisonDelay">' . $state['nextNights'] . ' ' . (($state['nextNights'] > 1) ? __('nuits', __FILE__) : __('nuit', __FILE__)) . '</span>';
		} else {
			$lines[] = __('Aucune réservation à venir', __FILE__);
		}
		if ((int) $this->getCache('stale', 0) == 1) {
			$last = (int) $this->getCache('lastSyncOk', 0);
			$lines[] = '<span class="label label-danger"><i class="fas fa-exclamation-triangle"></i> ' . __('Calendrier non lu', __FILE__) . (($last > 0) ? ' ' . __('depuis le', __FILE__) . ' ' . date('d/m H:i', $last) : '') . '</span>';
		}
		$html = '';
		foreach ($lines as $line) {
			$html .= '<div class="locsaisonLine">' . $line . '</div>';
		}
		$replace['#cmd#'] = template_replace(array(
			'#phase#' => $phase,
			'#phaseLabel#' => $labels[$phase][0],
			'#phaseClass#' => $labels[$phase][1],
			'#lines#' => $html,
		), $template);
		$replace['#eqLogic_class#'] = 'eqLogic_layout_default';
		return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'eqLogic')));
	}

	private function evaluate(array $_stays, $_now, $_feedFresh) {
		$registry = $this->getCache('registry', array());
		return locsaisonEngine::tick($_stays, is_array($registry) ? $registry : array(), $_now, array(
			'prepHours' => (float) $this->getConfiguration('preArrivalHours', 3),
			'initialized' => ((int) $this->getCache('initialized', 0) == 1),
			'feedFresh' => $_feedFresh,
			'timezone' => date_default_timezone_get(),
			'triggers' => array_values($this->triggers()),
			'knownTriggers' => is_array($known = $this->getCache('knownTriggers', null)) ? $known : array(),
		));
	}

	private function synchronize($_force, $_now) {
		$interval = max(5, (int) config::byKey('syncInterval', __CLASS__, 30)) * 60;
		if (!$_force && ($_now - (int) $this->getCache('lastSyncTry', 0)) < $interval) {
			return false;
		}
		$this->setCache('lastSyncTry', $_now);
		if ((int) $this->getCache('firstSyncTry', 0) == 0) {
			$this->setCache('firstSyncTry', $_now);
		}
		$sources = self::splitList($this->getConfiguration('icalUrls'), '/[\r\n]+/');
		if (count($sources) == 0) {
			$this->checkAndUpdateCmd('sync_ok', 0);
			return false;
		}
		$timezone = date_default_timezone_get();
		$calendars = array();
		foreach (self::readSources($sources, $timezone) as $report) {
			if (!$report['ok']) {
				log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ' . __('synchronisation échouée, dernier calendrier connu conservé', __FILE__) . ' (' . $report['label'] . ' : ' . $report['error'] . ')');
				$this->checkAndUpdateCmd('sync_ok', 0);
				return false;
			}
			$calendars[] = $report['events'];
		}
		$stays = locsaisonEngine::buildStays($calendars, array(
			'timezone' => $timezone,
			'checkinTime' => $this->getConfiguration('checkinTime', '15:00'),
			'checkoutTime' => $this->getConfiguration('checkoutTime', '11:00'),
			'ignoreKeywords' => self::splitList($this->getConfiguration('ignoreKeywords'), '/;/'),
		), $_now);
		$this->setCache('stays', $stays);
		$this->setCache('lastSyncOk', $_now);
		$this->checkAndUpdateCmd('sync_ok', 1);
		$this->checkAndUpdateCmd('last_sync', date(self::DATE_FORMAT, $_now));
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' : ' . count($stays) . ' ' . __('séjour(s) lu(s)', __FILE__));
		return true;
	}

	private function checkStale($_now) {
		$hours = (float) str_replace(',', '.', (string) config::byKey('staleHours', __CLASS__, 6));
		$configured = (count(self::splitList($this->getConfiguration('icalUrls'), '/[\r\n]+/')) > 0);
		$last = (int) $this->getCache('lastSyncOk', 0);
		$reference = ($last > 0) ? $last : (int) $this->getCache('firstSyncTry', 0);
		$stale = ($hours > 0 && $configured && $reference > 0 && ($_now - $reference) > $hours * 3600);
		$known = $this->getCache('stale', '');
		$wasStale = ((int) $known == 1);
		if ($known !== '' && $stale == $wasStale) {
			return;
		}
		if ($known === '' && !$stale) {
			$this->setCache('stale', 0);
			$this->checkAndUpdateCmd('sync_stale', 0);
			return;
		}
		$this->setCache('stale', $stale ? 1 : 0);
		$this->checkAndUpdateCmd('sync_stale', $stale ? 1 : 0);
		$this->refreshWidget();
		if (!$stale) {
			log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . __('le calendrier est de nouveau lu', __FILE__));
			return;
		}
		$since = ($last > 0) ? date(self::DATE_FORMAT, $last) : __('jamais', __FILE__);
		$text = $this->getHumanName() . ' : ' . __('le calendrier des réservations n\'est plus lu. Dernière lecture réussie', __FILE__) . ' : ' . $since . '. ' . __('Les prochains séjours peuvent être manqués', __FILE__) . '.';
		log::add(__CLASS__, 'error', $text);
		message::add(__CLASS__, $text, '', 'locsaison::stale::' . $this->getId());
		$errors = array();
		$tags = $this->tagsFor(null);
		$tags['#derniere_synchro#'] = $since;
		$this->executeActions($this->getConfiguration('actionSyncAlert', array()), $tags, $errors);
	}

	private function publish(array $_state, $_force) {
		$current = $_state['current'];
		$next = $_state['next'];
		$reference = $_state['reference'];
		$checkout = '';
		if ($current !== null) {
			$checkout = date(self::DATE_FORMAT, $current['checkout']);
		} elseif ($next !== null) {
			$checkout = date(self::DATE_FORMAT, $next['checkout']);
		}
		$values = array(
			'phase' => $_state['phase'],
			'occupied' => ($_state['phase'] == 'occupe') ? 1 : 0,
			'preparation' => ($_state['phase'] == 'preparation') ? 1 : 0,
			'next_checkin' => ($next !== null) ? date(self::DATE_FORMAT, $next['checkin']) : '',
			'next_checkout' => $checkout,
			'hours_before_checkin' => $_state['hoursBefore'],
			'nights' => ($reference !== null) ? $reference['nights'] : 0,
			'checkin_today' => $_state['checkinToday'] ? 1 : 0,
			'checkout_today' => $_state['checkoutToday'] ? 1 : 0,
			'summary' => ($reference !== null) ? $reference['summary'] : '',
			'reservation_code' => ($reference !== null) ? $reference['code'] : '',
			'phone_last4' => ($reference !== null) ? $reference['phone4'] : '',
		);
		$signature = md5(json_encode($values));
		if (!$_force && $this->getCache('publishedSignature', '') === $signature) {
			return;
		}
		$this->setCache('publishedSignature', $signature);
		foreach ($values as $logicalId => $value) {
			$this->checkAndUpdateCmd($logicalId, $value);
		}
		$this->setCache('widgetState', array(
			'phase' => $_state['phase'],
			'currentCheckout' => ($current !== null) ? $current['checkout'] : 0,
			'nextCheckin' => ($next !== null) ? $next['checkin'] : 0,
			'nextCheckout' => ($next !== null) ? $next['checkout'] : 0,
			'nextNights' => ($next !== null) ? $next['nights'] : 0,
		));
		$this->refreshWidget();
	}

	private function tagsFor($_stay) {
		$has = is_array($_stay);
		$last = (int) $this->getCache('lastSyncOk', 0);
		return array(
			'#logement#' => $this->getName(),
			'#arrivee#' => $has ? date(self::DATE_FORMAT, $_stay['checkin']) : '',
			'#depart#' => $has ? date(self::DATE_FORMAT, $_stay['checkout']) : '',
			'#nuits#' => $has ? $_stay['nights'] : '',
			'#reservation#' => $has ? $_stay['summary'] : '',
			'#code#' => $has ? $_stay['code'] : '',
			'#tel4#' => $has ? $_stay['phone4'] : '',
			'#derniere_synchro#' => ($last > 0) ? date(self::DATE_FORMAT, $last) : __('jamais', __FILE__),
			'#declencheur#' => '',
		);
	}

	private function executeActions($_actions, array $_tags, array &$_errors) {
		if (!is_array($_actions)) {
			return 0;
		}
		$executed = 0;
		foreach ($_actions as $action) {
			if (!is_array($action) || !isset($action['cmd']) || trim((string) $action['cmd']) === '') {
				continue;
			}
			try {
				$options = array();
				if (isset($action['options']) && is_array($action['options'])) {
					foreach ($action['options'] as $key => $value) {
						$options[$key] = is_string($value) ? str_replace(array_keys($_tags), array_values($_tags), $value) : $value;
					}
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
				$executed++;
			} catch (Throwable $e) {
				$_errors[] = $action['cmd'] . ' : ' . $e->getMessage();
				log::add(__CLASS__, 'error', $this->getHumanName() . ' : ' . __('erreur lors de l\'exécution de', __FILE__) . ' ' . $action['cmd'] . ' : ' . $e->getMessage());
			}
		}
		return $executed;
	}

	private function runEvent(array $_event) {
		$lists = self::actionLists();
		$labels = array(
			'prep' => __('préparation avant arrivée', __FILE__),
			'arrival' => __('arrivée', __FILE__),
			'departure' => __('départ', __FILE__),
			'cancel' => __('réservation annulée ou déplacée', __FILE__),
		);
		$stay = $_event['stay'];
		$errors = array();
		if ($_event['type'] == 'custom') {
			$triggers = $this->triggers();
			if (!isset($triggers[$_event['trigger']])) {
				return;
			}
			$trigger = $triggers[$_event['trigger']];
			log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . __('déclencheur', __FILE__) . ' « ' . $trigger['name'] . ' », ' . $trigger['label'] . ' (' . date(self::DATE_FORMAT, $stay['checkin']) . ' → ' . date(self::DATE_FORMAT, $stay['checkout']) . ')');
			$tags = $this->tagsFor($stay);
			$tags['#declencheur#'] = $trigger['name'];
			$this->executeActions($trigger['actions'], $tags, $errors);
			return;
		}
		log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . $labels[$_event['type']] . ' (' . date(self::DATE_FORMAT, $stay['checkin']) . ' → ' . date(self::DATE_FORMAT, $stay['checkout']) . ')');
		$this->executeActions($this->getConfiguration($lists[$_event['type']], array()), $this->tagsFor($stay), $errors);
	}
}

class locsaisonCmd extends cmd {

	public function dontRemoveCmd() {
		return true;
	}

	public function execute($_options = array()) {
		if ($this->getLogicalId() == 'refresh') {
			$this->getEqLogic()->tick(true);
		}
	}
}
