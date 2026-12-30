<?php

$events = json_decode(stream_get_contents(STDIN), true)['events'] ?? null;
if (! is_array($events)) {
    exit(1);
}
if (! $events) {
    echo "No appointments.\n";
}
foreach ($events as $event) {
    $time = $event['all_day'] ? 'All day' : substr($event['start'], 11, 5).'–'.substr($event['end'], 11, 5);
    $line = $time.'  '.$event['title'].(! empty($event['location']) ? ' · '.$event['location'] : '');
    echo preg_replace('/\p{Cc}/u', ' ', $line)."\n";
}
