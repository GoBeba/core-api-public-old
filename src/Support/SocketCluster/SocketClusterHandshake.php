<?php

namespace Fleetbase\Support\SocketCluster;

/**
 * Class SocketClusterHandshake.
 *
 * Represents a handshake message to be sent to a SocketCluster server.
 */
class SocketClusterHandshake extends SocketClusterMessage
{
    /**
     * The opcode for the message.
     *
     * @var string
     */
    protected $opcode = 'text';

    /**
     * Create a new SocketCluster Handshake Message instance.
     *
     * @param int         $cid       the socketcluster cid to use
     * @param string|null $authToken the pass the live-update server checks (SocketClusterPass)
     */
    public function __construct(int $cid, ?string $authToken = null)
    {
        parent::__construct('#handshake', [], $cid);

        if ($authToken !== null) {
            $this->setContent((string) json_encode(['event' => self::HANDSHAKE_EVENT, 'data' => ['authToken' => $authToken], 'cid' => $cid]));
        }
    }
}
