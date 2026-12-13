<?php

return [
    'invalid_code' => 'The pairing code is wrong, was already used or has expired.',
    'not_pairable' => 'Only an agent that is not paired yet can get a new code.',
    'already_revoked' => 'The agent was already cut off.',
    'agent_not_paired' => 'Choose a paired print agent.',
    'job_not_taken' => 'This print job is not being printed by the agent.',
    'offline_subject' => 'Print agent offline: :agent',
    'offline_body' => 'The print agent ":agent" of :project has not answered for :minutes minutes, so invoices sent to its printer will wait. Check that its computer is on and has internet.',
    'agent_silent' => 'The agent took the job and did not answer.',
    'problem_subject' => 'Invoice :reference was not printed',
    'problem_expired' => 'Invoice :reference was not printed: the printer :agent did not take it in 10 minutes. Check that the print agent is running, then reprint it.',
    'problem_failed' => 'Invoice :reference was not printed on :agent after several attempts. Check the printer, then reprint it.',
    'problem_reason' => 'Last problem: :error',
];
