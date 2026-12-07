"""Entry point: python -m ledger <port> <data-path>."""

import argparse
import logging
import signal
import sys

from .api import Api
from .server import make_server
from .store import Store


def main(argv: list[str] | None = None) -> None:
    parser = argparse.ArgumentParser(prog="serve", description="ledger JSON API server")
    parser.add_argument("port", type=int)
    parser.add_argument("data_path")
    args = parser.parse_args(argv)

    logging.basicConfig(level=logging.WARNING, stream=sys.stderr,
                        format="%(asctime)s %(levelname)s %(name)s: %(message)s")

    store = Store(args.data_path)
    server = make_server("127.0.0.1", args.port, Api(store))
    signal.signal(signal.SIGTERM, lambda *_: sys.exit(0))
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()
        store.close()


if __name__ == "__main__":
    main()
