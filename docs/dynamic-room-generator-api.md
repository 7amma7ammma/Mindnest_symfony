# Dynamic Room Generator API

This version does not generate or design maps. MindNest only authenticates the patient, stores the chosen WorkAdventure map/room URL, signs a short-lived access token, and redirects the patient to WorkAdventure.

Patients using the same `room_key` and WorkAdventure URL enter the same world, so WorkAdventure handles avatar movement, proximity chat, audio, and video.

## Patient Page

`GET /frontoffice/community-room`

Paste the WorkAdventure map or room URL from your WorkAdventure account, then join.

## API Endpoints

### Create Room

`POST /api/rooms/create`

```json
{
  "type": "peer-support",
  "sessionId": "anxiety-support",
  "roomName": "MindNest Anxiety Support",
  "mapUrl": "https://play.workadventu.re/_/global/your-map-url/map.json"
}
```

### Join Room

`POST /api/rooms/join`

```json
{
  "type": "peer-support",
  "sessionId": "anxiety-support",
  "mapUrl": "https://play.workadventu.re/_/global/your-map-url/map.json"
}
```

Example response:

```json
{
  "roomId": "peer-support-anxiety-support",
  "accessToken": "signed-short-lived-token",
  "config": {
    "roomName": "MindNest Anxiety Support",
    "roomId": "peer-support-anxiety-support",
    "mapUrl": "https://play.workadventu.re/_/global/your-map-url/map.json"
  },
  "redirectUrl": "https://play.workadventu.re/_/global/your-map-url/map.json#access_token=..."
}
```

### Config

`GET /api/rooms/{id}/config?token={accessToken}`

Returns the protected room metadata.

### Redirect

`GET /api/rooms/{id}/redirect?token={accessToken}`

Redirects the authenticated patient to the stored WorkAdventure URL.

## Environment

```dotenv
WORKADVENTURE_PLAY_BASE_URL=https://play.workadventu.re
WORKADVENTURE_DEFAULT_MAP_URL=
```

If `WORKADVENTURE_DEFAULT_MAP_URL` is set, it is used when no map URL is provided.
