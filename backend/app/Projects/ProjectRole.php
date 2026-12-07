<?php

namespace App\Projects;

/**
 * Role of a user inside one project. The same person can hold a different role in each project.
 *
 * What each role may do is decided by the permission story (ATB-2.4); here it is only stored.
 */
enum ProjectRole: string
{
    /** Can only look. */
    case Viewer = 'viewer';

    /** Creates and edits their own records and voids; never deletes. */
    case Operator = 'operator';

    /** Everything in the project, including deleting. */
    case Admin = 'admin';
}
