<?php

namespace App;

enum IntegrationHealthOutcome: string
{
    case VerifiedSuccess = 'verified_success';
    case UpstreamUnavailable = 'upstream_unavailable';
    case AuthenticationRejected = 'authentication_rejected';
    case RateLimited = 'rate_limited';
    case MalformedContract = 'malformed_contract';
    case UnclassifiedFailure = 'unclassified_failure';
}
