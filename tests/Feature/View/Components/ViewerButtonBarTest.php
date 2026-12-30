<?php

it('offers every view and option of a part', function () {
    $this->blade('<x-3d-viewer.button-bar.part-review />')
        ->assertSeeInOrder(['Normal', 'Harlequin', 'BFC', 'Photo', 'Main colour', 'Stud logos', 'Origin', 'Texture fallback', 'Reset']);
});

it('offers only the normal and photo view of a model, and stud logos', function () {
    $this->blade('<x-3d-viewer.button-bar.model />')
        ->assertSeeInOrder(['Normal', 'Photo', 'Stud logos', 'Reset'])
        ->assertDontSee(['Harlequin', 'BFC', 'Origin', 'Texture fallback', 'Main colour']);
});
