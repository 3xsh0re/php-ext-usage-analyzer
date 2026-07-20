<?php

function f(Redis $r)
{
    $r->get('x');
}