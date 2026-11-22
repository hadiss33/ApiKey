<?php

return [
    'not_found' => 'The requested item was not found.',
    'forbidden' => 'You do not have access to this section.',
    'access_denied' => 'The cartable is available to panel operators only.',
    'invalid_input' => 'The submitted data is invalid.',
    'server_error' => 'Internal server error. Please try again.',
    'saved' => 'Saved successfully.',
    'deleted' => 'Deleted successfully.',

    'letter' => [
        'not_found' => 'Letter not found.',
        'no_access' => 'You are not allowed to view this letter.',
        'requester_only' => 'Only the author of the letter can do this.',
        'not_editable' => 'The letter is no longer in progress and cannot be changed.',
        'blocked' => 'Letters from this origin organization to this destination are blocked.',
        'created' => 'Letter created.',
        'updated' => 'Letter updated.',
        'deleted' => 'Letter deleted.',
    ],

    'category' => [
        'not_found' => 'Category not found.',
        'no_steps' => 'No steps are defined for this category yet.',
        'executable_no_steps' => 'Executable categories cannot have steps.',
        'has_steps' => 'This category has steps and cannot become executable; delete the steps first.',
    ],

    'category_step' => [
        'not_found' => 'Category step not found.',
    ],

    'organization' => [
        'not_found' => 'Organization not found.',
    ],

    'receiver' => [
        'not_found' => 'The selected receiver does not exist or is inactive.',
    ],

    'workflow' => [
        'executable' => 'This letter is executable and cannot be approved or rejected.',
        'no_active_step' => 'This letter has no active step.',
        'rejected' => 'The letter was rejected and cannot continue.',
        'already_processed' => 'This step has already been processed.',
        'not_responsible' => 'You are not responsible for this step.',
        'invalid_target' => 'You can only return to the current step or an earlier one.',
        'target_not_found' => 'Target step not found.',
        'moved_next' => 'Step approved; the letter moved to the next step.',
        'finished' => 'All steps approved; the letter is finalized.',
        'rejected_done' => 'Letter rejected.',
        'returned' => 'The letter returned to the selected step.',
    ],

    'step' => [
        'not_found' => 'Step not found.',
        'position_passed' => 'A new step must come after the current step.',
        'not_editable' => 'This step has been processed and cannot be edited.',
        'not_deletable' => 'Only steps that have not been reached yet can be deleted.',
        'created' => 'Step created and added to the letter workflow.',
        'updated' => 'Step updated.',
        'deleted' => 'Step deleted.',
    ],

    'feedback' => [
        'requester_only' => 'Only the author of the letter can rate it.',
        'not_finished' => 'A rating can be submitted only after the letter is closed.',
        'saved' => 'Your rating was saved.',
    ],

    'spam' => [
        'not_found' => 'Block not found.',
        'duplicate' => 'This origin is already blocked for this destination.',
        'same_organization' => 'Origin and destination cannot be the same.',
        'enabled' => 'Block enabled.',
        'disabled' => 'Block disabled.',
    ],
];
