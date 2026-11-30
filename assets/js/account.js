(function () {
    'use strict';
    document.addEventListener('click', function (event) {
        var generate = event.target.closest('.fa-generate');
        if (generate) {
            var box = generate.closest('.fa-generator');
            var target = box.querySelector('.fa-target').value || window.location.origin + '/';
            var campaign = box.querySelector('.fa-campaign').value.trim();
            try {
                var url = new URL(target, window.location.origin);
                if (url.origin !== window.location.origin) {
                    window.alert('Odkaz musí směřovat na tento e-shop.');
                    return;
                }
                url.searchParams.set(box.dataset.refVar, box.dataset.code);
                if (campaign) {
                    url.searchParams.set('fa_campaign', campaign);
                } else {
                    url.searchParams.delete('fa_campaign');
                }
                box.querySelector('.fa-output input').value = url.toString();
            } catch (error) {
                window.alert('Zadejte platnou adresu stránky.');
            }
        }
        var copy = event.target.closest('.fa-copy');
        if (copy) {
            var input = copy.closest('.fa-output').querySelector('input');
            if (navigator.clipboard) {
                navigator.clipboard.writeText(input.value);
            } else {
                input.select();
                document.execCommand('copy');
            }
            var original = copy.textContent;
            copy.textContent = 'Zkopírováno';
            window.setTimeout(function () { copy.textContent = original; }, 1500);
        }
        var share = event.target.closest('.fa-share-button');
        if (share) {
            var generator = share.closest('.fa-generator');
            var link = share.dataset.url || (generator ? generator.querySelector('.fa-output input').value : '');
            if (!link) {
                return;
            }
            var encoded = encodeURIComponent(link);
            var network = share.dataset.network;
            var shareUrl = '';
            if (network === 'facebook') {
                shareUrl = 'https://www.facebook.com/sharer/sharer.php?u=' + encoded;
            } else if (network === 'whatsapp') {
                shareUrl = 'https://wa.me/?text=' + encoded;
            } else if (network === 'x') {
                shareUrl = 'https://twitter.com/intent/tweet?url=' + encoded;
            } else if (network === 'email') {
                window.location.href = 'mailto:?subject=' + encodeURIComponent('Doporučuji vám tento odkaz') + '&body=' + encoded;
                return;
            } else if (network === 'tiktok') {
                if (navigator.share) {
                    navigator.share({title: document.title, url: link}).catch(function () {});
                } else if (navigator.clipboard) {
                    navigator.clipboard.writeText(link);
                    window.alert('Odkaz byl zkopírován. Vložte jej do TikToku.');
                }
                return;
            }
            window.open(shareUrl, 'freshAffiliateShare', 'width=720,height=520,noopener,noreferrer');
        }
        var embedToggle = event.target.closest('.fa-embed-toggle');
        if (embedToggle) {
            var embedBox = embedToggle.closest('.fa-campaign-content').querySelector('.fa-embed-box');
            embedBox.hidden = !embedBox.hidden;
        }
        var embedCopy = event.target.closest('.fa-embed-copy');
        if (embedCopy) {
            var code = embedCopy.closest('.fa-embed-box').querySelector('textarea');
            if (navigator.clipboard) {
                navigator.clipboard.writeText(code.value);
            } else {
                code.select();
                document.execCommand('copy');
            }
            var copyLabel = embedCopy.textContent;
            embedCopy.textContent = 'Zkopírováno';
            window.setTimeout(function () { embedCopy.textContent = copyLabel; }, 1500);
        }
    });
}());
