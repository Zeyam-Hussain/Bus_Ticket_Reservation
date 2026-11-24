<?php

const COMPLAINT_STATES = [
    'INITIAL',
    'COLLECTING_DESCRIPTION',
    'COLLECTING_JOURNEY_DETAILS',
    'COLLECTING_MISSING_INFORMATION',
    'VERIFYING_PROFILE',
    'READY_FOR_CONFIRMATION',
    'SUBMITTED',
    'NEEDS_ADMIN_REVIEW',
];

function complaint_categories(string $message): array
{
    $rules = [
        'BUS_CLEANLINESS' => '/\b(dirty|filth|cleanliness|unclean|garbage|trash|stain)\b/i',
        'UNPLEASANT_SMELL' => '/\b(smell|smelled|smelly|odor|odour|stink|bad air)\b/i',
        'SEAT_CONDITION' => '/\b(seat|seating|cushion|uncomfortable)\b/i',
        'AIR_CONDITIONING' => '/\b(ac|air[- ]?condition|cooling|heater)\b/i',
        'TEMPERATURE' => '/\b(hot|cold|temperature|heat|freezing)\b/i',
        'OVERCROWDING' => '/\b(overcrowd|crowded|too many|standing passenger)\b/i',
        'NOISE' => '/\b(noise|loud|shouting|music)\b/i',
        'STAFF_BEHAVIOR' => '/\b(driver|conductor|staff|harass|rude|behavior|behaviour)\b/i',
        'UNSAFE_ENVIRONMENT' => '/\b(unsafe|danger|threat|assault|accident|fire|smoke|weapon)\b/i',
    ];
    $result = [];
    foreach ($rules as $category => $pattern) {
        if (preg_match($pattern, $message) === 1) $result[] = $category;
    }
    return $result ?: ['OTHER'];
}

function complaint_is_trigger(string $message): bool
{
    $m = mb_strtolower(trim($message));

    $policy_only = preg_match('/\b(policy|policies|procedure|procedures|how (can|do)|tell me|explain|detail|information|know|learn|payment methods|ticket prices|book a ticket)\b/i', $m) === 1;
    $journey_only = preg_match('/^(islamabad|lahore|karachi|peshawar)(\s+to\s+)(islamabad|lahore|karachi|peshawar)$/iu', trim($message)) === 1;
    if ($policy_only || $journey_only) return false;

    $explicit = preg_match('/\b(i want to (submit|file|register|report)|i have a complaint|i want to complain|report (a|an|my) (issue|problem|complaint)|submit (a|an) complaint|want to report (a|an)? ?(problem|issue|complaint))\b/i', $m) === 1
        || preg_match('/\breport (a|an|the)? ?(problem|issue|complaint).*journey\b/i', $m) === 1;
    $incident = preg_match('/\b(ac (was|is)|air[- ]?condition|bus (was )?(dirty|late|extremely dirty)|driver (was )?(rude|misbehav)|staff (treated|behav)|seat was occupied|charged twice|double charge|rude|harass|unsafe|unpleasant|bad environment|poor condition|not working|did not work|arrived .*late)\b/i', $m) === 1;
    $refund_problem = preg_match('/\b(i have|i am having|my|we were|was)\b[^.!?]{0,80}\b(problem|issue|charged twice|deducted|refund)\b/i', $m) === 1
        && preg_match('/\b(policy|how long|take|process|explain|tell me)\b/i', $m) !== 1;

    return $explicit || $incident || $refund_problem;
}

function complaint_is_ambiguous(string $message): bool
{
    return preg_match('/^\s*(refund|complaint|payment|bus|bad|issue|problem)\s*[.!?]*$/iu', $message) === 1;
}

function complaint_is_control(string $message): string
{
    $m = mb_strtolower(trim($message));
    if (preg_match('/^\s*(no|cancel(?:\s+(it|this complaint|complaint|submission))?|stop|never mind|not now)\s*[.!]*$/iu', $m) === 1) return 'cancel';
    if (preg_match('/\b(no\s*,?\s*(don.t|do not)\s+submit(\s+(it|this complaint))?|do(n.t| not)\s+submit|cancel\s+(this|my)?\s*(complaint|submission)|cancel it)\b/i', $m) === 1) return 'cancel';
    if (preg_match('/\b(wrong complaint|wrong details|mistake|change (the|my) (details|complaint)|edit|actually|i submitted the wrong|correct (it|the details))\b/i', $m) === 1) return 'edit';
    if (preg_match('/\b(i want to know something else|something else|pause|exit|leave this)\b/i', $m) === 1) return 'pause';
    if (preg_match('/^\s*(yes|yes\s*,?\s*submit(\s+it)?|submit(\s+it)?|confirm(ed)?|please submit|haan|ji haan)\s*[.!]*$/iu', $m) === 1) return 'confirm';
    return 'none';
}

function complaint_is_confirmation(string $message): bool
{
    return preg_match('/^\s*(yes|y|confirm|confirmed|submit|submit it|please submit|haan|ji haan|theek hai)\s*[.!]*$/iu', $message) === 1;
}

function complaint_is_cancellation(string $message): bool
{
    return preg_match('/^\s*(no|n|cancel|cancel it|stop|never mind|not now|nahin|nahi)\s*[.!]*$/iu', $message) === 1;
}

function complaint_is_urgent(string $message): bool
{
    return preg_match('/\b(accident|fire|smoke|weapon|assault|threat|danger|unsafe|emergency|injured|injury|medical)\b/i', $message) === 1;
}

function complaint_extract(string $message): array
{
    $data = ['categories' => complaint_categories($message)];
    $cities = [];
    if (preg_match('/\bsource(?:\s+city|\s+of\s+(?:the\s+)?bus)?\s*(?:is|:|-)?\s*(Karachi|Lahore|Islamabad|Peshawar).*?\bdestination(?:\s+city|\s+of\s+(?:the\s+)?bus)?\s*(?:is|:|-)?\s*(Karachi|Lahore|Islamabad|Peshawar)/iu', $message, $routeMatch)) {
        $cities = [$routeMatch[1], $routeMatch[2]];
    } elseif (preg_match('/\b(Karachi|Lahore|Islamabad|Peshawar)\b\s+(?:to|towards|-+)\s+\b(Karachi|Lahore|Islamabad|Peshawar)\b/iu', $message, $routeMatch)) {
        $cities = [$routeMatch[1], $routeMatch[2]];
    } else {
        foreach (['Karachi', 'Lahore', 'Islamabad', 'Peshawar'] as $city) {
            if (preg_match('/\b' . preg_quote($city, '/') . '\b/i', $message)) $cities[] = $city;
        }
    }
    if (count($cities) >= 2) {
        $data['source_city'] = ucfirst(mb_strtolower($cities[0]));
        $data['destination_city'] = ucfirst(mb_strtolower($cities[1]));
    }
    if (preg_match('/\b(?:booking|booking id|ticket|reservation)\s*(?:#|id)?\s*([A-Z0-9-]{3,})\b/i', $message, $m)) {
        $data['booking_id_input'] = ctype_digit($m[1]) ? (int) $m[1] : trim($m[1]);
    }
    date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? getenv('APP_TIMEZONE') ?: 'Asia/Karachi');
    $parsedDate = null;
    if (preg_match('/\b(20\d{2})[-\/]([01]?\d)[-\/](\d{1,2})\b/', $message, $m) &&
        checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        $parsedDate = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    } elseif (preg_match('/\b(\d{1,2})[-\/]([[:alpha:]]{3,9})[-\/](20\d{2}|\d{2})\b/i', $message, $m)) {
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
            'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        $month = $months[strtolower(substr($m[2], 0, 3))] ?? 0;
        $day = (int) $m[1];
        $year = (int) $m[3];
        if ($year < 100) $year += 2000;
        if ($month && checkdate($month, $day, $year)) {
            $parsedDate = sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    } elseif (preg_match('/\b(\d{1,2})\s+(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:tember)?|Sept|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)(?:\s+(20\d{2}|\d{2}))?\b/i', $message, $m)) {
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
            'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        $monthPrefix = strtolower(substr($m[2], 0, 3));
        $month = $months[$monthPrefix] ?? 0;
        $day = (int) $m[1];
        $year = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) date('Y');
        if ($year < 100) $year += 2000;
        if ($month && checkdate($month, $day, $year)) {
            $parsedDate = sprintf('%04d-%02d-%02d', $year, $month, $day);
        }
    } elseif (preg_match('/\b(yesterday|parson)\b/i', $message)) {
        $parsedDate = (new DateTimeImmutable('-1 day'))->format('Y-m-d');
    } elseif (preg_match('/\b(today(?:\s+(?:date|day))?|aaj(?:\s+(?:ki\s+tareekh|date)?)?)\b/i', $message)) {
        $parsedDate = (new DateTimeImmutable('today'))->format('Y-m-d');
    }
    if ($parsedDate !== null) {
        $data['incident_date'] = $parsedDate;
        $data['travel_date'] = $parsedDate;
    }
    if (preg_match('/\b(?:at|around|approximately)\s+(\d{1,2}(?::\d{2})?\s*(?:am|pm)?)\b/i', $message, $m)) {
        $data['incident_time'] = date('H:i:s', strtotime($m[1]));
    }
    if (preg_match('/\b(all journey|entire journey|throughout|whole trip)\b/i', $message)) $data['duration'] = 'ENTIRE_JOURNEY';
    elseif (preg_match('/\b(temporar|brief|short while|sometimes)\b/i', $message)) $data['duration'] = 'TEMPORARY';
    if (preg_match('/\b(resolved|fixed|repaired|addressed)\b/i', $message)) $data['resolved_during_journey'] = true;
    elseif (preg_match('/\b(not resolved|wasn.t fixed|continued)\b/i', $message)) $data['resolved_during_journey'] = false;
    return $data;
}

function complaint_merge(array $current, array $incoming): array
{
    foreach ($incoming as $key => $value) {
        if ($value === null || $value === '' || $value === []) continue;
        if ($key === 'categories') {
            $current[$key] = array_values(array_unique(array_merge((array) ($current[$key] ?? []), $value)));
        } else {
            $current[$key] = $value;
        }
    }
    return $current;
}

function complaint_get_draft(PDO $db, int $uid): array
{
    $stmt = $db->prepare('SELECT draft_id, state, data, verification_status FROM complaint_drafts WHERE user_id = :u');
    $stmt->execute([':u' => $uid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['draft_id' => null, 'state' => 'INITIAL', 'data' => [], 'verification_status' => 'PARTIALLY_VERIFIED'];
    $data = json_decode((string) $row['data'], true);
    return [
        'draft_id' => (int) $row['draft_id'],
        'state' => $row['state'],
        'data' => is_array($data) ? $data : [],
        'verification_status' => $row['verification_status'],
    ];
}

function complaint_verify(PDO $db, int $uid, array $data): array
{
    $where = ['b.user_id = :u', "b.booking_status IN ('confirmed', 'pending')"];
    $params = [':u' => $uid];
    if (isset($data['booking_id_input']) && ctype_digit((string) $data['booking_id_input'])) {
        $where[] = 'b.booking_id = :bid';
        $params[':bid'] = (int) $data['booking_id_input'];
    }
    $stmt = $db->prepare("SELECT b.booking_id, b.route_id, r.bus_id, r.source_city, r.destination_city,
        r.departure_time::date AS travel_date, b.booking_status, s.seat_number, bs.registration_number
        FROM booking b JOIN route r ON r.route_id = b.route_id
        JOIN seat s ON s.seat_id = b.seat_id JOIN bus bs ON bs.bus_id = r.bus_id
        WHERE " . implode(' AND ', $where) . " ORDER BY r.departure_time DESC LIMIT 10");
    $stmt->execute($params);
    $matches = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$matches) return ['status' => 'UNVERIFIED', 'matches' => [], 'reason' => 'No matching booking for the authenticated user.'];
    $filtered = array_values(array_filter($matches, function (array $row) use ($data): bool {
        if (!empty($data['source_city']) && strcasecmp($row['source_city'], $data['source_city']) !== 0) return false;
        if (!empty($data['destination_city']) && strcasecmp($row['destination_city'], $data['destination_city']) !== 0) return false;
        if (!empty($data['travel_date']) && $row['travel_date'] !== $data['travel_date']) return false;
        return true;
    }));
    if (!$filtered) return ['status' => 'MISMATCH', 'matches' => $matches, 'reason' => 'Reported booking, route, or travel date conflicts with the user booking records.'];
    if (count($filtered) > 1 && empty($data['booking_id_input'])) {
        return ['status' => 'PARTIALLY_VERIFIED', 'matches' => $filtered, 'reason' => 'Multiple bookings match; the user must identify the journey.'];
    }
    return ['status' => 'VERIFIED', 'matches' => [$filtered[0]], 'reason' => 'Authenticated user, booking, route, and travel details matched.'];
}

function complaint_severity(array $data): string
{
    $categories = $data['categories'] ?? [];
    if (in_array('UNSAFE_ENVIRONMENT', $categories, true)) return 'CRITICAL';
    if (in_array('STAFF_BEHAVIOR', $categories, true) || in_array('OVERCROWDING', $categories, true)) return 'HIGH';
    if (count($categories) > 1 || in_array('AIR_CONDITIONING', $categories, true) || in_array('TEMPERATURE', $categories, true)) return 'MEDIUM';
    return 'LOW';
}

function complaint_missing_fields(array $data): array
{
    $missing = [];
    if (empty($data['description'])) $missing[] = 'a detailed description of what happened';
    if (empty($data['incident_date']) && empty($data['travel_date'])) $missing[] = 'the date of the journey';
    if (empty($data['source_city']) || empty($data['destination_city'])) $missing[] = 'the route (source and destination cities)';
    return $missing;
}

function complaint_summary(array $data, string $verification): string
{
    $route = trim(($data['source_city'] ?? 'unknown') . ' to ' . ($data['destination_city'] ?? 'unknown'));
    return "Here is your complaint summary:\n- Category: " . implode(', ', $data['categories'] ?? ['OTHER']) .
        "\n- Details: " . ($data['description'] ?? 'not provided') .
        "\n- Journey: {$route} on " . ($data['travel_date'] ?? $data['incident_date'] ?? 'unknown') .
        "\n- Severity: " . complaint_severity($data) .
        "\n- Verification: {$verification}\n\nWould you like me to submit this complaint?";
}

function complaint_submit(PDO $db, int $uid, array $draft, string $submissionKey): array
{
    $data = $draft['data'];
    $missing = complaint_missing_fields($data);
    if ($missing) return ['ok' => false, 'message' => 'Before submission, please provide ' . implode(', ', $missing) . '.'];
    $duplicate = $db->prepare("SELECT c.complaint_reference, c.verification_status, c.severity, c.complaint_status
        FROM complaint_activity_logs l JOIN complaints c ON c.complaint_id = l.complaint_id
        WHERE l.actor_user_id = :u AND l.action = 'CREATED' AND l.details->>'submission_key' = :key
        LIMIT 1");
    $duplicate->execute([':u' => $uid, ':key' => $submissionKey]);
    $existing = $duplicate->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        return ['ok' => true, 'reference' => $existing['complaint_reference'], 'verification_status' => $existing['verification_status'],
            'severity' => $existing['severity'], 'status' => $existing['complaint_status']];
    }
    $verification = complaint_verify($db, $uid, $data);
    if ($verification['status'] !== 'VERIFIED') {
        return [
            'ok' => false,
            'message' => 'The complaint cannot be submitted because the journey details could not be fully verified. Please review the route, date, and booking reference. No complaint was submitted.',
        ];
    }
    $match = $verification['matches'][0] ?? [];
    $severity = complaint_severity($data);
    $status = $severity === 'CRITICAL' ? 'ESCALATED' : 'NEW';
    $db->beginTransaction();
    try {
        $insert = $db->prepare("INSERT INTO complaints
            (complaint_reference, user_id, complaint_type, categories, severity, description, incident_date, incident_time,
             route_id, booking_id, bus_id, verification_status, complaint_status, admin_priority)
            VALUES ('PENDING', :u, :type, CAST(:categories AS JSONB), :severity, :description, :incident_date, :incident_time,
             :route_id, :booking_id, :bus_id, :verification, :status, :priority) RETURNING complaint_id");
        $insert->execute([
            ':u' => $uid,
            ':type' => $data['categories'][0] ?? 'OTHER',
            ':categories' => json_encode($data['categories'] ?? ['OTHER']),
            ':severity' => $severity,
            ':description' => $data['description'],
            ':incident_date' => $data['incident_date'] ?? $data['travel_date'] ?? null,
            ':incident_time' => $data['incident_time'] ?? null,
            ':route_id' => $match['route_id'] ?? null,
            ':booking_id' => $match['booking_id'] ?? null,
            ':bus_id' => $match['bus_id'] ?? null,
            ':verification' => $verification['status'],
            ':status' => $status,
            ':priority' => $severity === 'CRITICAL' ? 'URGENT' : ($severity === 'HIGH' ? 'HIGH' : 'NORMAL'),
        ]);
        $id = (int) $insert->fetchColumn();
        $reference = 'CMP-' . date('Y') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        $db->prepare('UPDATE complaints SET complaint_reference = :r WHERE complaint_id = :id')
            ->execute([':r' => $reference, ':id' => $id]);
        $details = $db->prepare("INSERT INTO complaint_details
            (complaint_id, nature, duration, resolved_during_journey, additional_details, source_city, destination_city,
             travel_date, bus_registration, operator_name, seat_number)
            VALUES (:id, :nature, :duration, :resolved, :additional, :src, :dst, :travel, :reg, :operator, :seat)");
        $details->execute([
            ':id' => $id, ':nature' => implode(', ', $data['categories'] ?? []), ':duration' => $data['duration'] ?? null,
            ':resolved' => $data['resolved_during_journey'] ?? null, ':additional' => $data['additional_details'] ?? null,
            ':src' => $data['source_city'] ?? $match['source_city'] ?? null, ':dst' => $data['destination_city'] ?? $match['destination_city'] ?? null,
            ':travel' => $data['travel_date'] ?? $data['incident_date'] ?? $match['travel_date'] ?? null,
            ':reg' => $data['bus_registration'] ?? $match['registration_number'] ?? null, ':operator' => $data['operator_name'] ?? null,
            ':seat' => $data['seat_number'] ?? $match['seat_number'] ?? null,
        ]);
        $log = $db->prepare("INSERT INTO complaint_verification_logs (complaint_id, attempted_by, outcome, fields_checked, reason)
            VALUES (:id, :u, :outcome, CAST(:fields AS JSONB), :reason)");
        $log->execute([':id' => $id, ':u' => $uid, ':outcome' => $verification['status'],
            ':fields' => json_encode(['booking' => !empty($match), 'route' => !empty($data['source_city']) && !empty($data['destination_city']),
                'travel_date' => !empty($data['travel_date'] ?? $data['incident_date'])]), ':reason' => $verification['reason']]);
        $activity = $db->prepare("INSERT INTO complaint_activity_logs (complaint_id, actor_user_id, action, details)
            VALUES (:id, :u, 'CREATED', CAST(:details AS JSONB))");
        $activity->execute([':id' => $id, ':u' => $uid, ':details' => json_encode(['submission_key' => $submissionKey])]);
        $db->prepare('INSERT INTO complaint_admin_notifications (complaint_id) VALUES (:id) ON CONFLICT (complaint_id) DO NOTHING')
            ->execute([':id' => $id]);
        $db->prepare("UPDATE complaint_drafts SET state = 'SUBMITTED', last_submission_key = :key, updated_at = CURRENT_TIMESTAMP WHERE user_id = :u")
            ->execute([':key' => $submissionKey, ':u' => $uid]);
        $db->commit();
        return ['ok' => true, 'reference' => $reference, 'verification_status' => $verification['status'], 'severity' => $severity, 'status' => $status];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Complaint submission failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'The complaint could not be saved. Please try again.'];
    }
}

function complaint_handle_chat(PDO $db, int $uid, string $message, array $intents = []): ?array
{
    $draft = complaint_get_draft($db, $uid);
    $active = $draft['draft_id'] !== null && $draft['state'] !== 'SUBMITTED';

    if ($active) {
        $control = complaint_is_control($message);

        $leaveWorkflowIntents = ['payment','pricing','cancellation','baggage','schedule','route_search','booking'];
        $workflowAnswer = complaint_extract($message);
        $isJourneyAnswer = isset($workflowAnswer['incident_date']) || isset($workflowAnswer['travel_date'])
            || isset($workflowAnswer['source_city']) || isset($workflowAnswer['destination_city']);
        if ($control === 'none' && array_intersect($leaveWorkflowIntents, $intents) && !complaint_is_trigger($message) && !$isJourneyAnswer) {
            $db->prepare("DELETE FROM complaint_drafts WHERE user_id = :u")->execute([':u' => $uid]);
            return null;
        }
        if ($control === 'cancel') {
            $db->prepare("DELETE FROM complaint_drafts WHERE user_id = :u")->execute([':u' => $uid]);
            return ['answer' => 'The complaint submission was cancelled. No complaint was submitted. How else can I help you?', 'escalate' => false, 'intents' => ['complaint']];
        }
        if ($control === 'edit') {
            $draft['state'] = 'COLLECTING_MISSING_INFORMATION';
            $upsert = $db->prepare("UPDATE complaint_drafts SET state = :state, updated_at = CURRENT_TIMESTAMP WHERE user_id = :u");
            $upsert->execute([':u' => $uid, ':state' => $draft['state']]);
            return ['answer' => 'The complaint was not submitted. You can change the incident description, journey date, route, or booking reference.', 'escalate' => false, 'intents' => ['complaint']];
        }
        if ($control === 'pause') {
            $db->prepare("DELETE FROM complaint_drafts WHERE user_id = :u")->execute([':u' => $uid]);
            return ['answer' => 'The complaint draft is paused and has not been submitted. How can I help you?', 'escalate' => false, 'intents' => ['complaint']];
        }
        if (preg_match('/\b(i want to (submit|file|register|report)|i have a complaint|i want to complain|submit (a|an) complaint|report (a|an|the)? ?(problem|issue|complaint))\b/i', $message) === 1) {
            return ['answer' => 'You already have an active complaint draft. Please finish or cancel it before starting a new complaint. You can say cancel to close the current draft.', 'escalate' => false, 'intents' => ['complaint']];
        }
        if ($control === 'confirm') {
            if ($draft['state'] !== 'READY_FOR_CONFIRMATION') {
                return ['answer' => 'The complaint is not ready to submit yet. Please provide the remaining journey details; I will not submit it automatically.', 'escalate' => false, 'intents' => ['complaint']];
            }
            $result = complaint_submit($db, $uid, $draft, hash('sha256', $uid . '|' . json_encode($draft['data']) . '|' . date('Y-m-d')));
            if ($result['ok']) {
                $db->prepare("DELETE FROM complaint_drafts WHERE user_id = :u")->execute([':u' => $uid]);
                return ['answer' => "Your complaint has been submitted successfully. Your reference number is {$result['reference']}. Our support team will review the reported incident.", 'escalate' => $result['severity'] === 'CRITICAL', 'intents' => ['complaint'], 'submitted' => true, 'reference' => $result['reference']];
            }
            return ['answer' => $result['message'], 'escalate' => false, 'intents' => ['complaint']];
        }
    } else {
        $semanticComplaint = in_array('complaint_report', $intents, true);
        $liveIntents = ['booking', 'route_search', 'schedule', 'payment', 'pricing', 'cancellation', 'baggage'];
        if (complaint_is_ambiguous($message) || complaint_is_trigger($message) === false) return null;
        if (array_intersect($liveIntents, $intents) && !$semanticComplaint) return null;
        $draft['data'] = ['description' => trim($message), 'categories' => complaint_categories($message)];
    }

    $incoming = complaint_extract($message);
    if ($active) {
        $casual = preg_match('/^(nothing|just casual|casual|okay|ok|yes|no|thank you|thanks)[.! ]*$/iu', trim($message)) === 1;
        if ($casual) {
            return ['answer' => 'The complaint draft is still active, but no complaint information was changed. Please provide the missing details or say cancel to close it.', 'escalate' => false, 'intents' => ['complaint']];
        }

        $categoryDetails = complaint_categories($message);
        $correction = preg_match('/\b(change|update|correct|instead|actually|it was|it happened|description)\b/i', $message) === 1;
        if ($correction || $categoryDetails !== ['OTHER']) {
            $descriptionLength = mb_strlen(trim($message));
            if ($descriptionLength >= 12) {
                $incoming['description'] = trim($message);
            }
        }
    }

    $draft['data'] = complaint_merge($draft['data'], $incoming);
    if (complaint_is_urgent($message)) $draft['data']['urgent'] = true;

    $missing = complaint_missing_fields($draft['data']);
    $verification = complaint_verify($db, $uid, $draft['data']);
    $verified = $verification['status'] === 'VERIFIED';
    if ($missing) {
        $state = empty($draft['data']['description']) ? 'COLLECTING_DESCRIPTION' : 'COLLECTING_MISSING_INFORMATION';
    } elseif (!$verified) {
        $state = 'COLLECTING_MISSING_INFORMATION';
    } else {
        $state = 'READY_FOR_CONFIRMATION';
    }
    $draft['state'] = $state;
    $draft['verification_status'] = $verification['status'];

    $upsert = $db->prepare("INSERT INTO complaint_drafts (user_id, state, data, verification_status)
        VALUES (:u, :state, CAST(:data AS JSONB), :verification)
        ON CONFLICT (user_id) DO UPDATE SET state = EXCLUDED.state, data = EXCLUDED.data,
        verification_status = EXCLUDED.verification_status, updated_at = CURRENT_TIMESTAMP");
    $upsert->execute([':u' => $uid, ':state' => $state, ':data' => json_encode($draft['data']), ':verification' => $verification['status']]);

    if ($draft['data']['urgent'] ?? false) {
        $prefix = 'If anyone is in immediate danger, contact local emergency services and alert the driver or staff immediately. ';
    } else $prefix = '';
    if ($missing) {
        $question = $missing[0];
        return ['answer' => $prefix . 'I am sorry you had this experience. To report it properly, could you please provide ' . $question . '?', 'escalate' => !empty($draft['data']['urgent']), 'intents' => ['complaint']];
    }
    if (!$verified) {
        $correction = $verification['status'] === 'MISMATCH'
            ? 'the reported route or travel date does not match your confirmed or pending bookings'
            : ($verification['status'] === 'PARTIALLY_VERIFIED'
                ? 'multiple journeys match and one booking reference is needed to identify the exact journey'
                : 'no matching booking was found for this account');
        return [
            'answer' => $prefix . "I could not verify this complaint because {$correction}. Please provide the matching booking reference or correct journey details. The complaint has not been submitted.",
            'escalate' => !empty($draft['data']['urgent']),
            'intents' => ['complaint'],
        ];
    }
    return ['answer' => $prefix . complaint_summary($draft['data'], $verification['status']), 'escalate' => !empty($draft['data']['urgent']), 'intents' => ['complaint']];
}
