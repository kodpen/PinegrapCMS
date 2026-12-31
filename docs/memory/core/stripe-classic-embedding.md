---
name: stripe-classic-embedding
description: The classic Stripe library (1.17.2, includes/stripe) behind the 'Stripe' gateway, and the local patch that keeps it quiet on PHP 8.1 to 8.5
---

## Which code loads includes/stripe?
- Only `submit_order.php`, for the classic gateway 'Stripe' (`Stripe_Charge::create()`). The PaymentIntents gateway does not use it (`commerce/payment-driver-stripe.md`).
- It is Stripe's PHP library 1.17.2 from 2014 (`lib/Stripe/Stripe.php`, `VERSION`), classes named `Stripe_*`, no namespace.

## Why a local patch instead of a newer release?
- Every newer release is namespaced (`\Stripe\…`) and has another API: moving to one rewrites the classic gateway, a behaviour change of its own. But for the certificate check below, the patch changes no answer of the library.

## What does the patch change?
- `#[\ReturnTypeWillChange]` above `Stripe_Object::offsetGet()`/`offsetSet()`/`offsetExists()`/`offsetUnset()` and `Stripe_Util_Set::getIterator()` (8.1 reported them when the class loaded). PHP 7 reads the line as a comment.
- `Stripe_Error` declares `$httpStatus`, `$httpBody`, `$jsonBody`; `Stripe_CardError` and `Stripe_InvalidRequestError` declare `$param`; `Stripe_ApiRequestor` declares `private $_apiKey` (8.2 dynamic properties; the last was logged on every request until #13037).
- The class methods (`create()`, `retrieve()`, `all()`, `save()`, `delete()`, `constructFrom()`...) name their class with `__CLASS__`, not `get_class()` without arguments (8.3). `__CLASS__` is the same answer: the class the method is written in, not a subclass (`get_called_class()` would be).
- `"/v1/${base}"` is `"/v1/{$base}"` in `ApiResource.php` and `SingletonApiResource.php` (8.2).
- `Stripe_ApiRequestor::utf8()` calls `mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1')`, which gives the same bytes as `utf8_encode()` (8.2); the method already needed mbstring for `mb_detect_encoding()`.
- `checkSslCert()` throws `Stripe_ApiConnectionError` also when the socket gave no error number (a certificate that is not trusted); before, PHP 8 ended the checkout with an empty 500 page.
- The cURL handle is `unset()`, not passed to `curl_close()` (8.5, `deprecated-resource-free-calls.md`).

## What keeps it?
- `tests/stripe_library_php85_test.php` loads the library in its own PHP process that reports every error and runs the patched paths.
- A second test calls `Stripe_Charge::create()`, `retrieve()`, `Stripe_Customer::create()` and `refund()` against the closed port `https://127.0.0.1:1` (certificate preflight marked done, no network) and expects `Stripe_ApiConnectionError` from each with no notice.
- A third test fails on `curl_close()`, `utf8_encode()`, `get_class()` or `${` in its files. A library update re-applies the patch.
- Symptom fixed by #13037: the charge `submit_order.php` makes logged two deprecations on 8.3 and later, because the first test never sent a request.
