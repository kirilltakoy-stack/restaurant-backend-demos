<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Search;

use App\Search\Model\Menu\ValueObject\SearchCriteria;
use App\Search\Query\SearchMenuQuery;
use App\UI\Http\JsonResponder;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\ServiceUnavailable;
use App\UI\Http\OpenApi\Response\TooManyRequests;
use App\UI\Http\OpenApi\Response\ValidationError;
use App\UI\Http\Request\RequestMapper;
use App\UI\Http\Request\V1\Search\SearchRequest;
use App\UI\Http\Response\V1\Search\SearchResponse;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Get(
    path: '/v1/search',
    operationId: 'searchMenu',
    description: 'Без запроса доступны все блюда по фильтрам. До 1000 результатов. В markedName и markedItems совпадения обрамлены маркерами <mark> и </mark>. Выводить как текст.',
    summary: 'Поиск по названиям и ингредиентам',
    tags: ['Меню'],
    parameters: [
        new OA\Parameter(name: 'query', description: 'Поиск по названию и ингредиентам. Одно слово от трёх символов может быть фрагментом названия и стоять в любом месте запроса. По началу слова в ингредиентах ищется только последнее слово запроса. Обычные совпадения идут первыми.', in: 'query', schema: new OA\Schema(type: 'string', maxLength: SearchCriteria::MAX_LENGTH), example: 'лосось'),
        new OA\Parameter(name: 'category', in: 'query', schema: new OA\Schema(type: 'string', maxLength: SearchCriteria::MAX_LENGTH), example: 'Роллы'),
        new OA\Parameter(name: 'price', description: 'Цена до, включительно, в рублях', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 0), example: 400),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Блюда в порядке релевантности', content: new OA\JsonContent(ref: SearchResponse::class)),
        new OA\Response(ref: ValidationError::class, response: 422),
        new OA\Response(ref: TooManyRequests::class, response: 429),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(ref: ServiceUnavailable::class, response: 503),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class SearchAction
{
    public function __construct(private RequestMapper $mapper, private JsonResponder $json, private SearchMenuQuery $query)
    {
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $dto = $this->mapper->fromQuery($request, SearchRequest::class);
        $this->mapper->validate($dto);
        $hits = $this->query->execute($dto->criteria());

        return $this->json->respond(new SearchResponse($hits));
    }
}
