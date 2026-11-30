(function ($) {
    'use strict';
    $(document).on('click', '.fa-campaign-image-select', function () {
        var field = $('.fa-campaign-image-id');
        var preview = $('.fa-campaign-image-preview');
        var frame = wp.media({title: 'Vybrat obrázek kampaně', button: {text: 'Použít obrázek'}, multiple: false});
        frame.on('select', function () {
            var image = frame.state().get('selection').first().toJSON();
            field.val(image.id);
            preview.html('<img src="' + (image.sizes && image.sizes.medium ? image.sizes.medium.url : image.url) + '" alt="">');
        });
        frame.open();
    });
    $(document).on('click', '.fa-campaign-image-remove', function () {
        $('.fa-campaign-image-id').val('');
        $('.fa-campaign-image-preview').empty();
    });
}(jQuery));
