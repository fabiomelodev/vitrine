@props(['store', 'events' => []])
@php
    $load = \App\Support\StoreAnalytics::shouldLoad($store);
    $pixel = $load ? \App\Support\StoreAnalytics::pixelId($store) : null;
    $ga = $load ? \App\Support\StoreAnalytics::gaId($store) : null;
@endphp
@if ($pixel || $ga)
    {{-- Pixel da Meta e Google Analytics configurados pela loja (Configurações da loja › Divulgação) --}}
    @if ($ga)
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga }}"></script>
    @endif
    <script>
        (function () {
            var pixel = @js($pixel), ga = @js($ga);

            if (pixel) {
                !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
                n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
                t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
                document,'script','https://connect.facebook.net/en_US/fbevents.js');
                fbq('init', pixel);
                fbq('track', 'PageView');
            }

            if (ga) {
                window.dataLayer = window.dataLayer || [];
                window.gtag = function () { dataLayer.push(arguments); };
                gtag('js', new Date());
                gtag('config', ga);
            }

            // Formato único (GA4) traduzido para a Meta.
            var meta = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase', search: 'Search' };

            window.exiboTrack = function (name, p) {
                p = p || {};
                var items = p.items || [];

                if (pixel && window.fbq && meta[name]) {
                    var data = name === 'search'
                        ? { search_string: p.search_term }
                        : {
                            currency: p.currency || 'BRL',
                            value: p.value || 0,
                            content_type: 'product',
                            content_ids: items.map(function (i) { return i.id; }),
                            contents: items.map(function (i) { return { id: i.id, quantity: i.quantity || 1 }; }),
                            num_items: items.reduce(function (n, i) { return n + (i.quantity || 1); }, 0),
                        };
                    if (name === 'view_item' && items[0]) data.content_name = items[0].name;
                    fbq('track', meta[name], data, p.transaction_id ? { eventID: 'pedido-' + p.transaction_id } : undefined);
                }

                if (ga && window.gtag) {
                    var g = Object.assign({}, p, {
                        items: items.map(function (i) {
                            return { item_id: i.id, item_name: i.name, item_variant: i.variant, price: i.price, quantity: i.quantity || 1 };
                        }),
                    });
                    if (name === 'search') g = { search_term: p.search_term };
                    if (! g.coupon) delete g.coupon;
                    gtag('event', name, g);
                }
            };

            // Eventos enviados pelos componentes da vitrine (sacola, produto).
            window.addEventListener('storefront-track', function (e) {
                if (e.detail && e.detail.event) window.exiboTrack(e.detail.event, e.detail.params);
            });

            @foreach ($events as [$name, $params])
                window.exiboTrack(@js($name), @js($params));
            @endforeach
        })();
    </script>
    @if ($pixel)
        <noscript><img height="1" width="1" style="display:none" alt="" src="https://www.facebook.com/tr?id={{ $pixel }}&ev=PageView&noscript=1"></noscript>
    @endif
@endif
