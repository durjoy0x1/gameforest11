import multiprocessing

bind = "127.0.0.1:8000"          # Nginx proxies to this; never expose Gunicorn directly
workers = multiprocessing.cpu_count() * 2 + 1
worker_class = "sync"
timeout = 30
graceful_timeout = 30
keepalive = 5
accesslog = "/var/log/gameforest/gunicorn-access.log"
errorlog = "/var/log/gameforest/gunicorn-error.log"
loglevel = "info"
