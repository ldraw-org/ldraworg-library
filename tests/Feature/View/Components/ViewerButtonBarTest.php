<?php

it('offers every view of a part, but no stud logos', function () {
    $this->blade('<x-3d-viewer.button-bar.part-review />')
        ->assertSeeInOrder(['Normal', 'Harlequin', 'BFC', 'Photo', 'Origin', 'Texture fallback', 'Reset display', 'Reset camera'])
        ->assertDontSee('Stud logos');
});

it('offers only the normal and photo view of a model, and stud logos', function () {
    $this->blade('<x-3d-viewer.button-bar.model />')
        ->assertSeeInOrder(['Normal', 'Photo', 'Stud logos', 'Reset display', 'Reset camera'])
        ->assertDontSee(['Harlequin', 'BFC', 'Origin', 'Texture fallback']);
});
