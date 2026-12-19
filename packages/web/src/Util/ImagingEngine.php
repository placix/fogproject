<?php
/**
 * The server's imaging-engine admission rules.
 *
 * PHP version 7.4+
 *
 * @category ImagingEngine
 * @package  FOGProject
 * @license  http://opensource.org/licenses/gpl-3.0 GPLv3
 * @link     https://fogproject.org
 */

namespace FOG\Util;

use FOG\Base\FOGBase;
use FOG\Items\TaskType;
use FOG\Items\WinpeMedia;

/**
 * Image engine and task compatibility.
 */
final class ImagingEngine
{
    const PARTCLONE = 'partclone';
    const WIM = 'wim';

    /**
     * Validate an explicitly supplied engine before applying defaults.
     *
     * @param mixed $engine The supplied value
     *
     * @return void
     */
    public static function assertValue($engine): void
    {
        if (!in_array($engine, [self::PARTCLONE, self::WIM], true)) {
            throw new \InvalidArgumentException(
                _('Imaging engine must be partclone or wim.'),
                400
            );
        }
    }

    /**
     * The common admission decision for imaging paths.
     *
     * @param mixed  $image     The effective image
     * @param bool   $multicast Whether this is a multicast path
     *
     * @return string An empty string when the engine can run
     */
    public static function refusal($image, bool $multicast = false): string
    {
        if (!is_object($image)) {
            return _('Image is not valid');
        }
        $engine = $image->get('imageEngine');
        // Partial legacy image objects have no engine field. A full row has
        // the non-null schema default, and explicit writes are validated.
        if (in_array($engine, [self::PARTCLONE, '', null], true)) {
            return '';
        }
        if (self::WIM !== $engine) {
            return _('Unknown imaging engine.');
        }
        return $multicast
            ? _('WIM images do not support multicast.')
            : _('WIM imaging through WinPE is not available yet.');
    }

    /**
     * Refuse a task before creating or executing it.
     *
     * @param mixed  $image     The effective image
     * @param bool   $multicast Whether this is a multicast path
     *
     * @return void
     */
    public static function assertAllowed($image, bool $multicast = false): void
    {
        $reason = self::refusal($image, $multicast);
        if ('' !== $reason) {
            throw new \InvalidArgumentException($reason, 400);
        }
    }

    /**
     * The configured WinPE media for an immediate, host-bound imaging boot.
     * FOS and media-transfer callers must still use refusal().
     *
     * @param int $typeID The requested task type
     * @param int $hostID The registered host
     *
     * @return int The complete media ID, or zero when unavailable
     */
    public static function winpeTaskMedia(int $typeID, int $hostID): int
    {
        if ($hostID < 1 || !in_array($typeID, [
            TaskType::CAPTURE, TaskType::DEPLOY, TaskType::DEPLOY_NO_SNAPINS,
        ], true)) {
            return 0;
        }
        $id = filter_var(
            FOGBase::getSetting('FOG_WIM_TASK_BOOT_MEDIA'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 2147483647]]
        );
        if (false === $id) {
            return 0;
        }
        $media = new WinpeMedia($id);
        return $media->isValid() && $media->isComplete() ? $id : 0;
    }

    /**
     * Admit a new WIM boot through an existing registered-host task entry.
     *
     * @param mixed $image     The effective image
     * @param int   $typeID    The requested task type
     * @param int   $hostID    The registered host
     * @param bool  $multicast Whether this is a multicast request
     *
     * @return void
     */
    public static function assertTaskCreation($image, int $typeID, int $hostID, bool $multicast): void
    {
        if (!$multicast && is_object($image) && self::WIM === $image->get('imageEngine')
            && self::winpeTaskMedia($typeID, $hostID) > 0
        ) {
            return;
        }
        self::assertAllowed($image, $multicast);
    }
}
