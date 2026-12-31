<?php

$events = json_decode(stream_get_contents(STDIN), true)['events'] ?? null;
if (! is_array($events) || ! array_is_list($events)) {
    exit(1);
}
if (! $events) {
    echo "No appointments.\n";
}
$lines = [];
foreach ($events as $event) {
    if (! is_bool($event['all_day'] ?? null) || ! is_string($event['title'] ?? null)
        || ! is_string($event['location'] ?? '')) {
        exit(1);
    }
    if (! $event['all_day']) {
        foreach (['start', 'end'] as $field) {
            if (! is_string($event[$field] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $event[$field])) {
                exit(1);
            }
        }
    }
    $time = $event['all_day'] ? 'All day' : substr($event['start'], 11, 5).'–'.substr($event['end'], 11, 5);
    $line = $time.'  '.$event['title'].(! empty($event['location']) ? ' · '.$event['location'] : '');
    $lines[] = preg_replace('/\p{Cc}/u', ' ', $line)."\n";
}
echo implode('', $lines);
