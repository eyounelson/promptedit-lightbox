<?php

use App\Models\Media;
use App\Support\UuidPathGenerator;

return [
    'media_model' => Media::class,
    'path_generator' => UuidPathGenerator::class,
    'force_lazy_loading' => false,
];
