<?php

use App\Support\Knowledge\VectorLiteral;

it('formats vectors as pgvector literals', function () {
    expect(VectorLiteral::from([0.5, -0.25, 0, 1, 10.0]))->toBe('[0.5,-0.25,0,1,10]')
        ->and(VectorLiteral::from([0.123456789]))->toBe('[0.12345679]')
        ->and(VectorLiteral::from([]))->toBe('[]');
});
