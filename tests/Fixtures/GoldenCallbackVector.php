<?php

declare(strict_types=1);

namespace CryptPays\Laravel\Tests\Fixtures;

final class GoldenCallbackVector
{
    public const TIMESTAMP = '1735689600';

    public const REQUEST_TARGET = '/payments/callback?order_id=abc%2B123';

    public const BODY = '{"uuid":"9ab63121-41f8-4c56-9c28-c78e9b44b487","address_in":"0x2222222222222222222222222222222222222222","address_out":"0x1111111111111111111111111111111111111111","txid_in":"0xaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","txid_out":"0xbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb","confirmations":12,"value":"100.00","value_coin":"100.00","value_forwarded":"98.80","value_forwarded_coin":"98.80","fee":"1.00","fee_coin":"1.20","price":"1.00","coin":"bep20_usdt","result":"sent","pending":0}';

    public const SIGNATURE = 'B/ZDbqJvLn6QO3XmbJrE7UWKWrQxQTAxLduUK+AC4+q2PBGjeqUJivTXs0MEsU9Am/Vf+Gw+731VOSyOQ36pAwiI8XlUVWfdE5n/XqURpo6CiaBOCgXm2BH6opfsFYYOsImZSWHJ4PnlGo+deuD8hZ4IoxjABlqOh4wLasn9/z7HxlhPlvgDk64YgckB4Ft0b8VpfTdzvD1lGni0/7x8JeOTimV+NJ1IhCq2z606vj2dGumI9aKPJoz91DsDJVhI9KikU+NeDlw7uTW5wKUEaUu0DcQqGIVb3XYRJpr8mqPVifFpD9P3DI6964OSP4sLskCnUs3EO+rkS9oSkTCFJQ==';

    public const PUBLIC_KEY = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA7Yr8qTK6ej5l7gYQOvof
FF/wYUPHWEJfYSFM+mAgFPh8DKNni0XgR0/Kpbv6y3Pp5g6p5skcy9yS83YYIqT2
BuWG25HvYWVqc8ydFJn7beZZ6TuKuhILXAVKvYWPj9yqW+SwKvYVQXBVfMTxRGfK
HE9STsix3GumpNKL52UWZweOUZx6U+AtXrlZDhjmOlNb6PyfK9RhF7TuoEVF9yHt
7hhWMp3yWGs96mcCCBzNB260upOjn8fVxIfc7cNuqzzW/jQrBIUcU6Gd69MI+25W
enSOfr78webXwkjxD7q4wUzhD6t0hVX58ivD3Oz5m7uH2BVAWT+JDlMhzOzqW1Lr
rQIDAQAB
-----END PUBLIC KEY-----
PEM;
}
