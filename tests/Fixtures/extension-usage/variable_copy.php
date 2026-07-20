<?php

$x = new Redis();
$y = $x;
$y->get('x');