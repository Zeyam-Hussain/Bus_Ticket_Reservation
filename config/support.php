<?php

require_once __DIR__ . '/pricing.php';

const SUPPORT_CITIES = ['Karachi', 'Lahore', 'Islamabad', 'Peshawar'];

function support_cities(string $m): array
{
    $found = [];
    foreach (SUPPORT_CITIES as $c) {
        $p = mb_stripos($m, $c);
        if ($p !== false) $found[$p] = $c;
    }
    ksort($found);
    return array_values($found);
}

function support_intents(string $msg, array $history = []): array
{
    $m = mb_strtolower(trim($msg));

    if (preg_match('/^(assalam[o -]*alaikum|assalamualaikum|assalamu alaikum|assalamoalikum|salam|hello|hi|hii|hy|helo|hey|good morning|good evening)[!. ,?]*$/iu', $m) === 1
        || preg_match('/^hey\s*,?\s*(how are you|kese ho|kese hain)[?.! ]*$/iu', $m) === 1) return ['greeting'];
    if (preg_match('/\b(thank(s| you)|shukriya|jazakallah)\b|bohat acha jawab/iu', $m) === 1) return ['thanks'];
    if (preg_match('/\b(allah hafiz|khuda hafiz|goodbye|bye|take care|see you)\b/iu', $m) === 1) return ['goodbye'];
    if (preg_match('/^(nothing|just casual|nothing,?\s*just casual)[!. ,]*$/iu', $m) === 1) return ['general_conversation'];
    if (preg_match('/^(okay|ok|theek (hai|hay)|nice|good|really|yes|no|great|cool)[!. ,]*$/iu', $m) === 1) return ['acknowledgement'];
    if (preg_match('/^(tell me more|what about that|really|can you help me|i have a question|yaar.*question|mujhe.*question)[?.! ]*$/iu', $m) === 1) return ['clarification'];

    if (preg_match('/^(current (date|time)|date and time|what time|time is it|aaj ki tareekh|tareekh|what is the (date|time)).*[?.!]*$/iu', $m) === 1) return ['datetime'];

    if (preg_match('/\b(all routes|all available routes|available routes|list (all )?(routes|buses)|tell me about (all |the )?(routes|buses)|routes are available|buses are available)\b/iu', $m) === 1) {
        $semantic = support_semantic_intents($msg);
        $out = [];
        foreach (array_merge($semantic, ['route_search', 'schedule']) as $intent) {
            if (in_array($intent, ['greeting','general_conversation','general_question','thanks','acknowledgement','goodbye','clarification','unknown','datetime','booking','route_search','schedule','payment','pricing','cancellation','baggage','other_support'], true) && !in_array($intent, $out, true)) $out[] = $intent;
        }
        return $out;
    }

    $general_question = preg_match('/^(what is (artificial intelligence|ai|machine learning)|what is the difference between|tell me (about|something)|can you (explain|talk)|mujhe ai|who (are|developed)|what is your name|how (is|are) your day|how do computers work|can we talk about)/iu', $m) === 1;
    if ($general_question) return ['general_question'];
    if (preg_match('/\b(how are you|kese ho|kese hain|kya haal|aaj kya haal|main theek hoon|aap sunao|i am (doing )?(well|good)|i am learning|software engineering|technology)\b/iu', $m) === 1) return ['general_conversation'];

    $semantic = support_semantic_intents($msg);
    $fallback = [];
    if (preg_match('/\b(current (date|time)|date and time|what time|time is it|aaj ki tareekh|tareekh|clock)\b/iu', $m) === 1) $fallback[] = 'datetime';
    if (preg_match('/\b(my|mera|meri|mere)\b.*\b(booking|bookings|ticket|tickets|reservation|seat|seats|bus)\b|\bbooking (status|id)\b|#\d+/iu', $m) === 1) $fallback[] = 'booking';
    if (preg_match('/\b(my|mera|meri)\b.*\b(payment|refund|transaction)\b|\b(rejected|declined|failed|deducted|charged|successful|paid)\b/iu', $m) === 1) $fallback[] = 'payment';
    if (preg_match('/\b(bus|buses|available|schedule|depart|departure|arrive|arrival|timing|tomorrow|today|tonight|kal|aaj|active routes|next service|jana|jana hai)\b/iu', $m) === 1 || count(support_cities($m)) >= 2) $fallback[] = 'schedule';
    if (preg_match('/\b(price|prices|fare|fares|expensive|costly|dynamic|demand|surge|kiraya|kharcha)\b/iu', $m) === 1) {
        $fallback[] = 'pricing';
        if (preg_match('/\b(that|it|same|current|today|this)\b/iu', $m) === 1) $fallback[] = 'schedule';
    }
    if (preg_match('/\b(cancel\w*|cancellation)\b/iu', $m) === 1) $fallback[] = 'cancellation';
    if (preg_match('/\b(baggage|luggage|suitcase|hand bag|handbag|carry[- ]?on|weight limit|extra baggage|boarding terminal|prohibited items|not allowed|illegal items|hazardous|flammable|weapons)\b/iu', $m) === 1) $fallback[] = 'baggage';

    $out = [];
    foreach (array_merge($semantic, $fallback) as $intent) {
        if (!in_array($intent, $out, true)) $out[] = $intent;
    }
    $known = ['greeting', 'general_conversation', 'general_question', 'thanks', 'acknowledgement', 'goodbye', 'clarification', 'unknown', 'datetime', 'booking', 'route_search', 'schedule', 'payment', 'pricing', 'cancellation', 'baggage', 'other_support'];
    return array_values(array_filter($out, fn($i) => in_array($i, $known, true)));
}

function support_semantic_intents(string $msg): array
{
    $url = rtrim(pricing_env('AI_SERVICE_URL', 'http://ai_service:8000'), '/') . '/rag/intents';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['message' => $msg], JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Internal-Secret: ' . pricing_env('AI_SERVICE_SECRET', ''),
        ],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) return [];
    $decoded = json_decode($body, true);
    if (!is_array($decoded) || !is_array($decoded['intents'] ?? null)) return [];
    $allowed = ['greeting', 'general_conversation', 'general_question', 'thanks', 'acknowledgement', 'goodbye', 'clarification', 'unknown', 'datetime', 'booking', 'route_search', 'schedule', 'payment', 'pricing', 'cancellation', 'baggage', 'other_support'];
    $out = [];
    foreach ($decoded['intents'] as $item) {
        $intent = is_array($item) ? ($item['intent'] ?? null) : null;
        $confidence = is_array($item) ? (float) ($item['confidence'] ?? 0) : 0;
        if (is_string($intent) && in_array($intent, $allowed, true) && $confidence >= 0.62) $out[] = $intent;
    }
    return $out;
}

function support_is_escalation(string $msg): bool
{
    return preg_match('/(deducted|charged twice|double charge|duplicate payment|paisay kat|money .{0,20}(cut|gone|taken)|accident|harass|unsafe|stolen|lost my)/i', $msg) === 1;
}

function support_date_filter(string $m): ?array
{
    date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? getenv('APP_TIMEZONE') ?: 'Asia/Karachi');
    if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $m, $x) && checkdate((int) $x[2], (int) $x[3], (int) $x[1])) {
        return ['date' => $x[0]];
    }
    if (preg_match('/\b(tomorrow|kal)\b/iu', $m)) return ['date' => (new DateTimeImmutable('+1 day'))->format('Y-m-d')];
    if (preg_match('/\b(today|tonight|aaj)\b/iu', $m)) return ['date' => (new DateTimeImmutable('today'))->format('Y-m-d')];
    if (preg_match('/\b(yesterday|parson)\b/iu', $m)) return ['date' => (new DateTimeImmutable('-1 day'))->format('Y-m-d')];
    return null;
}

function support_direct_answer(string $msg, array $intents): ?string
{
    date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? getenv('APP_TIMEZONE') ?: 'Asia/Karachi');
    $m = mb_strtolower(trim($msg));

    if (preg_match('/\b(who are you|what is (?:your|u(r)?r) (?:name|identity)|what are you|tell me about (?:yourself|you)|tum (?:kon|kaun) ho|aap kon hain)\b/iu', $m) === 1) {
        return 'I am AllRide\'s support assistant. I can help with bookings, tickets, payments, refunds, schedules and fares.';
    }
    if (preg_match('/^(assalam[o -]*alaikum|assalamualaikum|assalamu alaikum|assalamoalikum|assalam|salam|hello|hi|hii|hy|helo|hey|good morning|good evening)[!. ,?]*$/iu', $m) === 1) {
        return 'Wa Alaikum Assalam! How can I help you today?';
    }
    if (in_array('greeting', $intents, true) && preg_match('/\b(how are you|kese ho|kese hain)\b/iu', $m) === 1) {
        return 'I\'m doing well, thank you! How are you?';
    }
    if (in_array('thanks', $intents, true)) {
        return 'You’re welcome! Happy to help.';
    }
    if (in_array('goodbye', $intents, true)) {
        return 'Allah Hafiz! Take care.';
    }
    if (in_array('acknowledgement', $intents, true)) {
        return 'Sure. What would you like to do next?';
    }
    if (in_array('general_conversation', $intents, true)) {
        if (preg_match('/\b(how are you|kese ho|kese hain|kya haal|aaj kya haal)\b/iu', $m)) return 'I\'m doing well, thank you! How are you?';
        if (preg_match('/\b(i am doing|main theek|i am learning|doing well)\b/iu', $m)) return 'Glad to hear that! I\'m happy to continue chatting or help with AllRide travel questions.';
        return null;
    }
    if (in_array('datetime', $intents, true)) {
        return 'The current date and time in AllRide is ' . (new DateTimeImmutable('now'))->format('l, d M Y H:i:s') . ' (Asia/Karachi).';
    }
    if (in_array('greeting', $intents, true) && count($intents) === 1) {
        return 'Wa-Alaikum-Assalam! How can I help you with AllRide bookings, tickets, payments, refunds, schedules or fares?';
    }
    if (in_array('clarification', $intents, true) || count($intents) === 0) {
        return 'What would you like help with? I can assist with AllRide bookings, tickets, payments, refunds, schedules or fares.';
    }
    return null;
}

function support_relevant_history(array $history, string $latest, array $intents): array
{
    $support = ['booking', 'route_search', 'schedule', 'payment', 'pricing', 'cancellation', 'baggage', 'other_support'];
    if (!array_intersect($support, $intents)) return [];

    $follow_up = preg_match('/\b(fare|fares|price|prices|cost|their|those|them|it|that|same|about|what about|tomorrow|kal|available|buses|timing)\b/iu', $latest) === 1;
    if (!$follow_up) return [];

    $entity = '/\b(Karachi|Lahore|Islamabad|Peshawar|tomorrow|today|kal|aaj|bus|route|booking|ticket)\b/iu';
    for ($i = count($history) - 1; $i >= 0; $i--) {
        if (($history[$i]['role'] ?? '') === 'user' && preg_match($entity, $history[$i]['content'] ?? '') === 1) {
            $selected = [$history[$i]];
            if (isset($history[$i + 1]) && ($history[$i + 1]['role'] ?? '') === 'assistant') $selected[] = $history[$i + 1];
            return array_values(array_filter($selected, fn($turn) => mb_strlen($turn['content'] ?? '') <= 800));
        }
    }
    return [];
}

function support_effective_message(string $message, array $history): string
{
    $m = mb_strtolower(trim($message));
    $explicit_route = count(support_cities($m)) >= 2;
    $needs_context = preg_match('/\b(tomorrow|kal|what about|available|buses|timing|that|those|their|it|fare|fares|price|cost|current|today)\b/iu', $m) === 1;
    if ($explicit_route || !$needs_context) return $message;

    for ($i = count($history) - 1; $i >= 0; $i--) {
        if (($history[$i]['role'] ?? '') !== 'user') continue;
        $previous = (string) $history[$i]['content'];
        if (count(support_cities(mb_strtolower($previous))) >= 2
            && preg_match('/\b(bus|buses|route|fare|travel|ticket|available|timing)\b/iu', $previous) === 1) {
            return trim($message . ' ' . $previous);
        }
    }
    return $message;
}

function support_find_routes(PDO $db, string $msg, int $limit = 8): array
{
    $m = mb_strtolower($msg);
    $cities = support_cities($m);
    date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? getenv('APP_TIMEZONE') ?: 'Asia/Karachi');
    $now = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    $where = ["r.status = 'active'", "r.departure_time > CAST(:now AS TIMESTAMP)"];
    $p = [':now' => $now];
    if (count($cities) >= 2) {
        $where[] = "r.source_city = :src AND r.destination_city = :dst";
        $p[':src'] = $cities[0];
        $p[':dst'] = $cities[1];
    } elseif (count($cities) === 1) {
        $where[] = "(r.source_city = :c1 OR r.destination_city = :c2)";
        $p[':c1'] = $cities[0];
        $p[':c2'] = $cities[0];
    }
    $d = support_date_filter($m);
    if ($d && isset($d['date'])) {
        $where[] = "r.departure_time::date = CAST(:d AS DATE)";
        $p[':d'] = $d['date'];
    } else {
        $where[] = "r.departure_time < CAST(:horizon AS TIMESTAMP)";
        $p[':horizon'] = (new DateTimeImmutable('+7 days'))->format('Y-m-d H:i:s');
    }
    $st = $db->prepare("SELECT r.route_id, r.source_city, r.destination_city, r.departure_time, r.arrival_time,
        r.base_fare, bs.bus_type,
        bs.total_capacity - (SELECT COUNT(*) FROM booking k WHERE k.route_id = r.route_id
        AND k.booking_status IN ('pending','confirmed')) AS seats_available
        FROM route r JOIN bus bs ON bs.bus_id = r.bus_id
        WHERE " . implode(' AND ', $where) . " ORDER BY r.departure_time LIMIT " . (int) $limit);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function support_facts_bookings(PDO $db, int $uid, string $msg): array
{
    $p = [':u' => $uid];
    $extra = '';
    if (preg_match('/(?:#|booking(?:\s+id)?\s*)(\d{1,9})/i', $msg, $x)) {
        $extra = ' AND b.booking_id = :bid';
        $p[':bid'] = (int) $x[1];
    }
    $st = $db->prepare("SELECT b.booking_id, b.booking_status, b.booking_date, b.cancellation_date,
        COALESCE(b.fare_charged, ROUND(r.base_fare)::int) AS fare_pkr,
        ROUND(r.base_fare)::int AS base_fare_pkr, s.seat_number,
        r.source_city, r.destination_city, r.departure_time,
        pay.transaction_status AS payment_status
        FROM booking b JOIN route r ON r.route_id = b.route_id JOIN seat s ON s.seat_id = b.seat_id
        LEFT JOIN LATERAL (
            SELECT transaction_status FROM payment WHERE booking_id = b.booking_id ORDER BY paid_at DESC LIMIT 1
        ) pay ON TRUE
        WHERE b.user_id = :u $extra ORDER BY b.booking_date DESC LIMIT 5");
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = [
            'booking_id' => (int) $r['booking_id'], 'status' => $r['booking_status'],
            'route' => $r['source_city'] . ' to ' . $r['destination_city'],
            'departure' => $r['departure_time'], 'seat' => $r['seat_number'],
            'fare_pkr' => (int) $r['fare_pkr'], 'base_fare_pkr' => (int) $r['base_fare_pkr'],
            'payment_status' => $r['payment_status'] ?? 'no payment recorded',
            'booked_on' => $r['booking_date'], 'cancelled_on' => $r['cancellation_date'],
        ];
    }
    return $out;
}

function support_facts_payments(PDO $db, int $uid): array
{
    $st = $db->prepare("SELECT p.payment_id, p.booking_id, p.total_amount, p.payment_method,
        p.transaction_status, p.paid_at FROM payment p JOIN booking b ON b.booking_id = p.booking_id
        WHERE b.user_id = :u ORDER BY p.paid_at DESC LIMIT 5");
    $st->execute([':u' => $uid]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = [
            'payment_id' => (int) $r['payment_id'], 'booking_id' => (int) $r['booking_id'],
            'amount_pkr' => (int) round((float) $r['total_amount']), 'method' => $r['payment_method'],
            'status' => $r['transaction_status'], 'paid_at' => $r['paid_at'],
            'note' => 'The reason for a rejected payment is not stored in the system.',
        ];
    }
    return $out;
}

function support_facts_schedule(PDO $db, int $uid, array $routes, ?string $search_date = null): array
{
    $buses = [];
    foreach ($routes as $r) {
        $q = pricing_active_quote($db, $uid, (int) $r['route_id']);
        $buses[] = [
            'route' => $r['source_city'] . ' to ' . $r['destination_city'],
            'departure' => $r['departure_time'], 'arrival' => $r['arrival_time'],
            'bus_type' => $r['bus_type'], 'seats_available' => max(0, (int) $r['seats_available']),
            'fare_pkr' => $q ? (int) $q['fare'] : (int) round((float) $r['base_fare']),
            'fare_type' => $q ? 'your locked fare' : 'base fare',
        ];
    }
    return [
        'buses' => $buses,
        'search_date' => $search_date,
        'note' => 'Departure terminal is not stored in the system. A base fare may change to a locked dynamic fare when the customer opens the bus while logged in.',
    ];
}

function support_pricing_route_ids(PDO $db, int $uid, string $msg, array $routes): array
{
    if (count(support_cities(mb_strtolower($msg))) > 0) {
        return array_map(fn($r) => (int) $r['route_id'], array_slice($routes, 0, 2));
    }
    $st = $db->prepare("SELECT b.route_id FROM booking b JOIN route r ON r.route_id = b.route_id
        WHERE b.user_id = :u AND b.booking_status <> 'cancelled' AND r.departure_time > NOW()
        ORDER BY r.departure_time LIMIT 1");
    $st->execute([':u' => $uid]);
    $id = $st->fetchColumn();
    return $id ? [(int) $id] : [];
}

function support_facts_pricing(PDO $db, int $uid, array $route_ids): array
{
    $s = pricing_settings($db);
    $out = ['dynamic_pricing_active' => $s['mode'] === 'live', 'routes' => []];
    foreach ($route_ids as $rid) {
        $f = pricing_route_features($db, (int) $rid);
        if (!$f) continue;
        $cap = (int) $f['total_capacity'];
        $booked = (int) $f['booked'];
        $load = $cap > 0 ? $booked / $cap : 0;
        $hours = (float) $f['hours_to_departure'];
        $factors = [];
        if ($load >= 0.7) $factors[] = 'most seats on this bus are already booked (' . round($load * 100) . '% full)';
        elseif ($load <= 0.3) $factors[] = 'few seats are booked so far (' . round($load * 100) . '% full)';
        if ($hours < 24) $factors[] = 'departure is less than 24 hours away';
        elseif ($hours > 120) $factors[] = 'departure is more than 5 days away';
        if ((int) $f['departure_dow'] >= 4) $factors[] = 'departure is on a Friday, Saturday or Sunday';
        if ($cap > 0 && (int) $f['bookings_24h'] / $cap >= 0.3) $factors[] = 'many seats were booked in the last 24 hours';

        $rec = $db->prepare("SELECT predicted_demand FROM pricing_recommendations WHERE route_id = :r ORDER BY generated_at DESC LIMIT 1");
        $rec->execute([':r' => $rid]);
        $pd = $rec->fetchColumn();
        $level = $pd === false ? null : ((float) $pd < 0.35 ? 'low' : ((float) $pd < 0.65 ? 'moderate' : 'high'));
        $base = (int) round((float) $f['base_fare']);
        $q = pricing_active_quote($db, $uid, (int) $rid);
        $your = $q ? (int) $q['fare'] : $base;
        $out['routes'][] = [
            'seats_booked' => $booked, 'seats_total' => $cap, 'hours_to_departure' => round($hours),
            'predicted_demand_level' => $level, 'factors_in_play' => $factors,
            'base_fare_pkr' => $base, 'your_fare_pkr' => $your,
            'fare_type' => $q ? 'your locked fare' : 'base fare',
            'fare_compared_to_base' => $your > $base ? 'higher' : ($your < $base ? 'lower' : 'same'),
        ];
    }
    return $out;
}

function support_build_facts(PDO $db, int $uid, string $msg, array $intents): array
{
    $has = fn(string $i): bool => in_array($i, $intents, true);
    $facts = [];
    $routes = [];
    $route_query_failed = false;
    if ($has('schedule') || $has('route_search') || $has('pricing')) {
        try {
            $routes = support_find_routes($db, $msg);
        } catch (Throwable $e) {
            error_log('Support live route query failed');
            $route_query_failed = true;
        }
    }
    if ($has('booking') || $has('payment')) $facts['your_bookings'] = support_facts_bookings($db, $uid, $msg);
    if ($has('payment')) $facts['your_payments'] = support_facts_payments($db, $uid);
    if ($has('schedule') || $has('route_search')) {
        $date = support_date_filter(mb_strtolower($msg));
        $facts['upcoming_buses'] = $route_query_failed
            ? ['buses' => null, 'search_date' => $date['date'] ?? null, 'query_status' => 'unavailable']
            : support_facts_schedule($db, $uid, $routes, $date['date'] ?? null);
    }
    if ($has('pricing') && !$route_query_failed) $facts['pricing'] = support_facts_pricing($db, $uid, support_pricing_route_ids($db, $uid, $msg, $routes));
    if ($route_query_failed) $facts['live_data_status'] = 'unavailable';
    return $facts;
}

function support_call_ai(array $payload): ?array
{
    $url = rtrim(pricing_env('AI_SERVICE_URL', 'http://ai_service:8000'), '/') . '/rag/chat';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 100,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Internal-Secret: ' . pricing_env('AI_SERVICE_SECRET', ''),
        ],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        error_log("Support AI call failed (HTTP $code)");
        return null;
    }
    $j = json_decode($body, true);
    if (!is_array($j) || !isset($j['answer']) || !is_string($j['answer']) || trim($j['answer']) === '') return null;
    return [
        'answer' => mb_substr(trim($j['answer']), 0, 1500),
        'sources' => array_values(array_filter((array) ($j['sources'] ?? []), 'is_string')),
    ];
}
