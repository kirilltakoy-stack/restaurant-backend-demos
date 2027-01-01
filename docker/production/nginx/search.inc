set $search_upstream http://search-nginx;

location = /v1/search {
    limit_req zone=search_ip burst=30 nodelay;
    limit_req zone=search_all burst=50 nodelay;
    include /etc/nginx/portfolio/proxy.inc;
    proxy_pass $search_upstream;
}
location = /search/doc {
    set $page docs;
    limit_req zone=docs_ip burst=20 nodelay;
    limit_req zone=docs_all burst=40 nodelay;
    rewrite ^ /doc break;
    include /etc/nginx/portfolio/proxy.inc;
    proxy_pass $search_upstream;
}
