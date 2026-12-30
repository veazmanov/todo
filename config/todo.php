<?php

return [
    'inference_token' => env('HETZNER_INFERENCE_TOKEN'),
    'model' => env('TODO_AI_MODEL', 'zai-org/GLM-5.3-Flash'),
    'login' => env('TODO_SSH_LOGIN'),
    'user_id' => env('TODO_USER_ID'),
];
