{{-- The user's verification status as words (not a deal status). Used on Profile and Verification. --}}
@switch($user->verification_status)
    @case('verified') <span class="status status-done">Verified</span> @break
    @case('pending') <span class="status">Waiting for review</span> @break
    @case('rejected') <span class="status status-problem">Rejected</span> @break
    @default <span class="status">Not verified</span>
@endswitch
