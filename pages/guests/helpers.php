<?php
// pages/guests/helpers.php — shared validation, event-scoping, and UI helpers
// for Role 2 (Guest List & RSVPs + Food & Drinks Assignment).

const VALID_RSVP_STATUSES  = ['Pending', 'Attending', 'Maybe', 'Declined'];
const VALID_ITEM_CATEGORIES = ['Food', 'Drink', 'Supplies'];
const VALID_ITEM_STATUSES  = ['Needed', 'Assigned', 'Brought'];

/**
 * Returns true when the current page was included by the root index.php router.
 */
function isLoadedViaRouter(): bool {
    $headerPath = realpath(__DIR__ . '/../../includes/header.php');
    return $headerPath !== false && in_array($headerPath, get_included_files(), true);
}

/**
 * Builds a URL to a page in pages/guests/ or pages/food/ that works whether
 * called from the root router (index.php?page=...) or directly inside pages/<feature>/.
 */
function featureUrl(string $feature, string $file = 'index.php', array $params = []): string {
    $query = $params ? ('?' . http_build_query($params)) : '';

    if ($file === 'index.php') {
        $routerParams = array_merge(['page' => $feature], $params);
        $prefix = isLoadedViaRouter() ? 'index.php' : '../../index.php';
        return $prefix . '?' . http_build_query($routerParams);
    }

    if (isLoadedViaRouter()) {
        return "pages/{$feature}/{$file}{$query}";
    }

    // Direct access from inside pages/guests/ or pages/food/.
    return "../{$feature}/{$file}{$query}";
}

/**
 * Loads all events and resolves the currently selected event.
 * If ?event_id= is provided and valid, uses it; otherwise defaults to the latest event if any exist.
 *
 * @return array{events: array, event: ?array, eventId: ?int, invalidEventId: bool}
 */
function resolveEventContext(PDO $pdo): array {
    $events = $pdo->query("SELECT event_id, title, event_date, location FROM events ORDER BY event_date DESC")->fetchAll();

    $requestedId = getCurrentEventId();
    $invalidEventId = false;
    $selectedEvent = null;

    if ($requestedId !== null) {
        foreach ($events as $ev) {
            if ((int)$ev['event_id'] === $requestedId) {
                $selectedEvent = $ev;
                break;
            }
        }
        if ($selectedEvent === null) {
            $invalidEventId = true;
        }
    } elseif (!empty($events)) {
        // Auto-select the most recent event so navbar links work immediately.
        $selectedEvent = $events[0];
    }

    return [
        'events'         => $events,
        'event'          => $selectedEvent,
        'eventId'        => $selectedEvent ? (int)$selectedEvent['event_id'] : null,
        'invalidEventId' => $invalidEventId,
    ];
}

/**
 * Fetches a single event by ID (or returns null).
 */
function findEventById(PDO $pdo, int $eventId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM events WHERE event_id = ?");
    $stmt->execute([$eventId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Fetches all guests for a given event, ordered alphabetically.
 */
function getEventGuests(PDO $pdo, int $eventId): array {
    $stmt = $pdo->prepare("SELECT guest_id, name, email, phone, rsvp_status FROM guests WHERE event_id = ? ORDER BY name ASC");
    $stmt->execute([$eventId]);
    return $stmt->fetchAll();
}

/**
 * Validates guest form input and checks for duplicate email within the same event.
 *
 * @return array{0: array, 1: array} [$cleanData, $errors]
 */
function validateGuestInput(array $input, PDO $pdo, int $eventId, ?int $excludeGuestId = null): array {
    $errors = [];

    $name       = trim((string)($input['name'] ?? ''));
    $email      = trim((string)($input['email'] ?? ''));
    $phone      = trim((string)($input['phone'] ?? ''));
    $rsvpStatus = trim((string)($input['rsvp_status'] ?? 'Pending'));
    $notes      = trim((string)($input['notes'] ?? ''));

    // Name validation.
    if ($name === '') {
        $errors[] = 'Guest name is required.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'Guest name must be between 2 and 100 characters.';
    }

    // Email validation (optional, must be valid if provided).
    if ($email !== '') {
        if (mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            // Prevent duplicate guest emails within the same event.
            if ($excludeGuestId !== null) {
                $stmt = $pdo->prepare("SELECT guest_id FROM guests WHERE event_id = ? AND LOWER(email) = LOWER(?) AND guest_id != ?");
                $stmt->execute([$eventId, $email, $excludeGuestId]);
            } else {
                $stmt = $pdo->prepare("SELECT guest_id FROM guests WHERE event_id = ? AND LOWER(email) = LOWER(?)");
                $stmt->execute([$eventId, $email]);
            }
            if ($stmt->fetch()) {
                $errors[] = 'A guest with that email is already on this event\'s guest list.';
            }
        }
    }

    // Phone validation (optional).
    if ($phone !== '') {
        if (mb_strlen($phone) > 30 || !preg_match('/^[0-9+\-\s().]{7,30}$/', $phone)) {
            $errors[] = 'Phone number must be 7–30 characters (digits, spaces, +, -, parentheses).';
        }
    }

    // RSVP status validation.
    if (!in_array($rsvpStatus, VALID_RSVP_STATUSES, true)) {
        $errors[] = 'Invalid RSVP status selected.';
    }

    // Notes validation.
    if (mb_strlen($notes) > 255) {
        $errors[] = 'Notes must be 255 characters or fewer.';
    }

    $clean = [
        'name'        => $name,
        'email'       => $email !== '' ? $email : null,
        'phone'       => $phone !== '' ? $phone : null,
        'rsvp_status' => $rsvpStatus,
        'notes'       => $notes !== '' ? $notes : null,
    ];

    return [$clean, $errors];
}

/**
 * Validates food/drink item input and verifies guest-to-item linking belongs to the same event.
 *
 * @return array{0: array, 1: array} [$cleanData, $errors]
 */
function validateItemInput(array $input, PDO $pdo, int $eventId): array {
    $errors = [];

    $itemName   = trim((string)($input['item_name'] ?? ''));
    $category   = trim((string)($input['category'] ?? 'Food'));
    $quantity   = trim((string)($input['quantity'] ?? '1'));
    $assignedRaw = trim((string)($input['assigned_to'] ?? ''));
    $status     = trim((string)($input['status'] ?? 'Needed'));
    $notes      = trim((string)($input['notes'] ?? ''));

    // Item name validation.
    if ($itemName === '') {
        $errors[] = 'Item name is required.';
    } elseif (mb_strlen($itemName) < 2 || mb_strlen($itemName) > 100) {
        $errors[] = 'Item name must be between 2 and 100 characters.';
    }

    // Category validation.
    if (!in_array($category, VALID_ITEM_CATEGORIES, true)) {
        $errors[] = 'Invalid category selected.';
    }

    // Quantity validation.
    if ($quantity === '') {
        $errors[] = 'Quantity is required (e.g., "2 trays", "3 bottles", or "1").';
    } elseif (mb_strlen($quantity) > 50) {
        $errors[] = 'Quantity must be 50 characters or fewer.';
    }

    // Data linking validation: assigned guest must exist AND belong to this event.
    $assignedTo = null;
    if ($assignedRaw !== '') {
        if (!ctype_digit($assignedRaw)) {
            $errors[] = 'Invalid guest selected for assignment.';
        } else {
            $candidateId = (int)$assignedRaw;
            $stmt = $pdo->prepare("SELECT guest_id FROM guests WHERE guest_id = ? AND event_id = ?");
            $stmt->execute([$candidateId, $eventId]);
            if (!$stmt->fetch()) {
                $errors[] = 'Selected guest does not belong to this event.';
            } else {
                $assignedTo = $candidateId;
            }
        }
    }

    // Status validation.
    if (!in_array($status, VALID_ITEM_STATUSES, true)) {
        $errors[] = 'Invalid item status selected.';
    }

    // Keep status consistent with assignment when user leaves default status.
    if ($assignedTo !== null && $status === 'Needed') {
        $status = 'Assigned';
    } elseif ($assignedTo === null && $status === 'Assigned') {
        $status = 'Needed';
    }

    // Notes validation.
    if (mb_strlen($notes) > 255) {
        $errors[] = 'Notes must be 255 characters or fewer.';
    }

    $clean = [
        'item_name'   => $itemName,
        'category'    => $category,
        'quantity'    => $quantity,
        'assigned_to' => $assignedTo,
        'status'      => $status,
        'notes'       => $notes !== '' ? $notes : null,
    ];

    return [$clean, $errors];
}

/**
 * Bootstrap badge class for an RSVP status.
 */
function rsvpBadgeClass(string $status): string {
    return match ($status) {
        'Attending' => 'bg-success',
        'Maybe'     => 'bg-warning text-dark',
        'Declined'  => 'bg-danger',
        default     => 'bg-secondary',
    };
}

/**
 * Bootstrap badge class for a potluck item category.
 */
function categoryBadgeClass(string $category): string {
    return match ($category) {
        'Food'     => 'bg-primary',
        'Drink'    => 'bg-info text-dark',
        'Supplies' => 'bg-dark',
        default    => 'bg-secondary',
    };
}

/**
 * Bootstrap badge class for a potluck item status.
 */
function itemStatusBadgeClass(string $status): string {
    return match ($status) {
        'Brought'  => 'bg-success',
        'Assigned' => 'bg-primary',
        default    => 'bg-warning text-dark',
    };
}
