(function () {
    'use strict';
    if (!window.FreshAffiliateTracking || !window.URLSearchParams || !window.fetch) {
        return;
    }
    var config = window.FreshAffiliateTracking;
    var params = new URLSearchParams(window.location.search);
    var affiliate = params.get(config.referralVar);
    if (!affiliate) {
        return;
    }
    var body = new URLSearchParams();
    body.set('action', 'fresh_affiliate_track');
    body.set('nonce', config.nonce);
    body.set('affiliate', affiliate);
    body.set('url', window.location.href);
    body.set('referrer', document.referrer || '');
    body.set('campaign', params.get('fa_campaign') || '');
    window.fetch(config.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
        body: body.toString()
    }).catch(function () {});
}());
