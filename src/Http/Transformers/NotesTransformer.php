<?php

namespace NextDeveloper\CRM\Http\Transformers;

use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Cache\CacheHelper;
use NextDeveloper\CRM\Database\Models\Notes;
use NextDeveloper\Commons\Http\Transformers\AbstractTransformer;
use NextDeveloper\CRM\Http\Transformers\AbstractTransformers\AbstractNotesTransformer;

/**
 * Class NotesTransformer. This class is being used to manipulate the data we are serving to the customer
 *
 * @package NextDeveloper\CRM\Http\Transformers
 */
class NotesTransformer extends AbstractNotesTransformer
{

    /**
     * @param Notes $model
     *
     * @return array
     */
    public function transform(Notes $model)
    {
        $transformed = Cache::get(
            CacheHelper::getKey('Notes', $model->uuid, 'Transformed')
        );

        if(!$transformed) {
            $transformed = parent::transform($model);

            Cache::set(
                CacheHelper::getKey('Notes', $model->uuid, 'Transformed'),
                $transformed
            );
        }

        return array_merge($transformed, self::author($model));
    }

    /**
     * Who wrote the note, so the team sees each other's notes on a customer with a name (leo4#1543). Resolved outside
     * the cached payload and without the role filter: the cache is shared by every reader, and a reader may not see
     * the author in their own user list.
     *
     * @return array{iam_user_id: string|null, author_name: string|null}
     */
    private static function author(Notes $model): array
    {
        static $authors = [];

        $userId = (int) $model->iam_user_id;

        if (! array_key_exists($userId, $authors)) {
            $user = \NextDeveloper\IAM\Database\Models\Users::withoutGlobalScopes()->where('id', $userId)->first();

            $name = $user ? trim((string) ($user->fullname ?: trim($user->name . ' ' . $user->surname))) : '';

            $authors[$userId] = [
                'iam_user_id' => $user?->uuid,
                'author_name' => $name !== '' ? $name : null,
            ];
        }

        return $authors[$userId];
    }
}
