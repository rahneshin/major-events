<?php

use Illuminate\Support\Facades\DB;

it('runs the test suite on PostgreSQL', function () {
    expect(DB::getDriverName())->toBe('pgsql');
});

it('has the pgvector extension enabled', function () {
    $row = DB::selectOne("select extname from pg_extension where extname = 'vector'");

    expect($row)->not->toBeNull();
});
